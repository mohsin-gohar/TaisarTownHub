<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MediaFile;
use App\Services\FileVaultCrypto;
use App\Services\MalwareScanner;
use App\Support\MalwareScanResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * End-to-end agency file flows with the OPT-IN private R2 backend.
 *
 * These tests do NOT touch Cloudflare: `Storage::fake('r2')` swaps the disk
 * driver, `AGENCY_DOCUMENTS_DISK=r2` is simulated via config, and every byte
 * still goes through SecureFileStore (encrypted at rest, private key layout).
 * They prove the application wiring before any live switch:
 *   - upload writes only to the private R2 disk, never the local vault,
 *   - version upload retains the superseded object on R2,
 *   - fail-open hold stays non-downloadable until a rescan promotes it,
 *   - permanent document delete removes the R2 object and releases quota,
 *   - media delete removes the R2 object and releases quota.
 *
 * Real R2 connectivity/checksum evidence remains an external gate; this test
 * must never be presented as proof that a live bucket works.
 */
class AgencyDocumentsR2DiskFlowTest extends EnterpriseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        Storage::fake('quarantine');
        Storage::fake('r2');

        config([
            'filesystems.agency_documents_disk' => 'r2',
            'vault.encryption.enabled' => true,
            'malware.fail_closed' => true,
        ]);

        $this->bindVerdict(MalwareScanResult::clean('clamav'));
    }

    private function bindVerdict(MalwareScanResult $result): void
    {
        $this->app->instance(MalwareScanner::class, new class($result) implements MalwareScanner {
            public function __construct(private MalwareScanResult $result) {}

            public function scan(string $filePath): MalwareScanResult
            {
                return $this->result;
            }

            public function isAvailable(): bool
            {
                return ! $this->result->skipped;
            }
        });
    }

    private function uploader(): array
    {
        return $this->agencyUser([
            'documents.view', 'documents.upload', 'documents.download',
            'documents.update', 'documents.delete', 'documents.manage_permissions',
            'documents.view_sensitive', 'manage_media', 'upload_media',
        ], 'document_manager');
    }

    /** Deterministic pseudo-PDF payload — sniffs as application/pdf. */
    private function pdfBytes(int $kb, string $marker = ''): string
    {
        return "%PDF-1.4\n" . $marker . str_repeat("1 0 obj\n<< >>\nendobj\n", $kb * 50);
    }

    private function upload($user, string $name = 'r2-deed.pdf', int $kb = 20, string $marker = '')
    {
        return $this->post('/api/agency/documents', [
            'file' => UploadedFile::fake()->createWithContent($name, $this->pdfBytes($kb, $marker)),
            'title' => 'R2 Deed',
            'category' => 'other',
        ], $this->authHeaders($this->tokenFor($user)));
    }

    public function test_document_store_and_download_on_private_r2_disk(): void
    {
        [$user] = $this->uploader();
        $headers = $this->authHeaders($this->tokenFor($user));

        $id = $this->upload($user)
            ->assertStatus(201)
            ->assertJsonPath('document.status', 'active')
            ->assertJsonPath('document.scan_status', 'scanned_clean')
            ->json('document.id');

        $row = Document::findOrFail($id);

        // Bytes live only on the private R2 disk.
        Storage::disk('r2')->assertExists($row->disk_path);
        Storage::disk('documents')->assertMissing($row->disk_path);
        Storage::disk('quarantine')->assertMissing($row->disk_path);

        // Encrypted at rest on R2 — never plaintext.
        $raw = (string) Storage::disk('r2')->get($row->disk_path);
        $this->assertStringNotContainsString('%PDF-1.4', $raw);
        $this->assertTrue(FileVaultCrypto::isEncrypted($raw));

        // Authorised download decrypts transparently from R2.
        $download = $this->get("/api/agency/documents/{$id}/download", $headers)->assertStatus(200);
        $this->assertStringContainsString('%PDF-1.4', $download->streamedContent());
    }

    public function test_version_upload_retains_old_object_and_streams_new_version_from_r2(): void
    {
        [$user] = $this->uploader();
        $headers = $this->authHeaders($this->tokenFor($user));

        $id = $this->upload($user, 'r2-versioned.pdf', 20, 'VERSION-ONE-MARKER')
            ->assertStatus(201)
            ->json('document.id');
        $first = Document::findOrFail($id);

        $this->post("/api/agency/documents/{$id}/versions", [
            'file' => UploadedFile::fake()->createWithContent(
                'r2-versioned-v2.pdf',
                $this->pdfBytes(15, 'VERSION-TWO-MARKER')
            ),
            'note' => 'second revision',
        ], $headers)->assertStatus(200)->assertJsonPath('document.version', 2);

        $second = Document::findOrFail($id);
        $this->assertNotSame($first->disk_path, $second->disk_path);

        // Current + superseded objects both stay on R2 (audit retention).
        Storage::disk('r2')->assertExists($second->disk_path);
        Storage::disk('r2')->assertExists($first->disk_path);
        Storage::disk('documents')->assertMissing($second->disk_path);

        $this->assertDatabaseHas('document_versions', [
            'document_id' => $id,
            'disk_path' => $first->disk_path,
        ]);

        $download = $this->get("/api/agency/documents/{$id}/download", $headers)->assertStatus(200);
        $this->assertStringContainsString('VERSION-TWO-MARKER', $download->streamedContent());
    }

    public function test_fail_open_hold_on_r2_stays_undownloadable_until_rescan_promotes_it(): void
    {
        [$user] = $this->uploader();
        $headers = $this->authHeaders($this->tokenFor($user));

        config(['malware.fail_closed' => false]);
        $this->bindVerdict(MalwareScanResult::skipped('clamav', 'clamav_not_available'));

        $id = $this->upload($user, 'r2-held.pdf')
            ->assertStatus(201)
            ->assertJsonPath('document.status', 'quarantined')
            ->assertJsonPath('document.scan_status', 'skipped')
            ->json('document.id');

        $row = Document::findOrFail($id);
        Storage::disk('r2')->assertExists($row->disk_path);

        // Unscanned bytes never leave storage.
        $this->get("/api/agency/documents/{$id}/download", $headers)->assertStatus(423);

        // Administrator rescan with a real clean verdict promotes the hold.
        $this->bindVerdict(MalwareScanResult::clean('clamav'));
        $this->post("/api/agency/documents/{$id}/rescan", [], $headers)
            ->assertStatus(200)
            ->assertJsonPath('document.status', 'active')
            ->assertJsonPath('document.scan_status', 'scanned_clean');

        $promoted = Document::findOrFail($id);
        $this->assertSame($row->disk_path, $promoted->disk_path);
        Storage::disk('r2')->assertExists($promoted->disk_path);

        $this->get("/api/agency/documents/{$id}/download", $headers)->assertStatus(200);
    }

    public function test_permanent_delete_removes_r2_object_and_releases_quota(): void
    {
        [$user] = $this->uploader();
        $headers = $this->authHeaders($this->tokenFor($user));

        $id = $this->upload($user, 'r2-delete.pdf')->assertStatus(201)->json('document.id');
        $row = Document::findOrFail($id);

        Storage::disk('r2')->assertExists($row->disk_path);

        // Soft delete retains bytes and keeps them accounted.
        $this->deleteJson("/api/agency/documents/{$id}", [], $headers)->assertStatus(200);
        Storage::disk('r2')->assertExists($row->disk_path);
        $this->getJson('/api/agency/documents/storage-usage', $headers)
            ->assertStatus(200)
            ->assertJsonPath('used_bytes', $row->size_bytes);

        // Permanent delete only succeeds after the physical object is gone.
        $this->deleteJson("/api/agency/documents/{$id}/permanent", [], $headers)->assertStatus(200);

        Storage::disk('r2')->assertMissing($row->disk_path);
        Storage::disk('documents')->assertMissing($row->disk_path);
        $this->assertDatabaseMissing('documents', ['id' => $id]);
        $this->assertSame(0, DocumentVersion::where('document_id', $id)->count());

        $this->getJson('/api/agency/documents/storage-usage', $headers)
            ->assertStatus(200)
            ->assertJsonPath('used_bytes', 0);
    }

    public function test_media_delete_removes_r2_object_and_releases_quota(): void
    {
        [$user] = $this->uploader();
        $headers = $this->authHeaders($this->tokenFor($user));

        $secret = "\xFF\xD8\xFF\xE0" . 'R2-MEDIA-BYTES-' . Str::random(24);
        $media = $this->post('/api/agency/media', [
            'file' => UploadedFile::fake()->createWithContent('r2-banner.jpg', $secret),
            'title' => 'R2 Banner',
            'visibility' => 'public',
        ], $headers)->assertStatus(201)->json('media');

        $row = MediaFile::findOrFail($media['id']);

        Storage::disk('r2')->assertExists($row->disk_path);
        Storage::disk('documents')->assertMissing($row->disk_path);

        $this->getJson('/api/agency/documents/storage-usage', $headers)
            ->assertStatus(200)
            ->assertJsonPath('used_bytes', $row->size_bytes);

        $this->deleteJson("/api/agency/media/{$row->id}", [], $headers)->assertStatus(200);

        Storage::disk('r2')->assertMissing($row->disk_path);
        $this->assertDatabaseMissing('media_files', ['id' => $row->id]);

        $this->getJson('/api/agency/documents/storage-usage', $headers)
            ->assertStatus(200)
            ->assertJsonPath('used_bytes', 0);
    }
}
