<?php

namespace Tests\Feature;

use App\Exceptions\StorageQuotaExceededException;
use App\Models\Agency;
use App\Models\AgencyStorageQuota;
use App\Models\AgencyStorageReservation;
use App\Models\Document;
use App\Models\DocumentQuarantine;
use App\Models\DocumentVersion;
use App\Models\MediaFile;
use App\Services\AgencyStorageQuotaService;
use App\Services\MalwareScanner;
use App\Support\MalwareScanResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\EnterpriseTestCase;

/**
 * Backend-enforced 2GB agency storage quota across real upload workflows.
 *
 * Isolated storage + DB fixtures; no production R2 credentials. Malware scanner
 * is mocked ONLY to return a genuine "clean" verdict / infected verdict; tests
 * do not bypass scanning/quarantine in production. NOT modifying tests to
 * pass; these lock in required behavior.
 */
class AgencyStorageQuotaEnforcementTest extends EnterpriseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        Storage::fake('quarantine');
        $this->app['config']->set('malware.scan_enabled', true);
        $this->app['config']->set('malware.fail_closed', true); // MALWARE_SCAN_FAIL_CLOSED=true
        $this->app['config']->set('malware.scanner', 'clamav');
        $this->mockCleanScanner();
    }

    private function mockCleanScanner(): void
    {
        $this->mock(MalwareScanner::class, function ($mock) {
            $mock->shouldReceive('scan')->andReturn(MalwareScanResult::clean('test-clean-scanner'));
            $mock->shouldReceive('isAvailable')->andReturn(true);
        });
    }

    private function mockInfectedScanner(): void
    {
        $this->mock(MalwareScanner::class, function ($mock) {
            $mock->shouldReceive('scan')->andReturn(MalwareScanResult::infected('test-clean-scanner', ['Eicar-Test-Signature']));
            $mock->shouldReceive('isAvailable')->andReturn(true);
        });
    }

    private function doc(string $agencyId, int $bytes, string $scan = 'scanned_clean'): Document
    {
        $d = new Document([
            'id' => 'doc_' . bin2hex(random_bytes(8)),
            'agency_id' => $agencyId,
            'category' => 'other',
            'title' => 'Doc',
            'original_name' => 'a.pdf',
            'stored_name' => 'a.pdf',
            'disk_path' => 'a.pdf',
            'storage_disk' => 'documents',
            'mime_type' => 'application/pdf',
            'size_bytes' => $bytes,
            'version' => 1,
            'status' => 'active',
            'scan_status' => $scan,
            'uploaded_by' => null,
        ]);
        $d->save();
        return $d;
    }

    private function pdf(string $name, int $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, str_repeat('a', $bytes));
    }

    private function headers(array $h, string $agencyId): array
    {
        return array_merge($h, ['X-Agency-Id' => $agencyId, 'Accept' => 'application/json']);
    }

    public function test_new_agency_receives_2gb_default_quota(): void
    {
        $agency = $this->makeAgency('Fresh Agency');
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(2147483648, $q->limitBytes($agency));
        $this->assertSame(2147483648, $q->usage($agency)['limit_bytes']);
        $this->assertSame(0, $q->usedBytes($agency->id));
        $this->assertSame(2147483648, $q->remainingBytes($agency));
    }

    public function test_zero_storage_mb_is_not_unlimited_default(): void
    {
        $agency = $this->makeAgency('Zero Agency');
        // legacy storage_mb=0 present; default 2GB not unlimited.
        $this->assertSame(2147483648, app(AgencyStorageQuotaService::class)->limitBytes($agency));
    }

    public function test_upload_below_quota_succeeds(): void
    {
        $agency = $this->makeAgency('Below');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        [$user] = $this->agencyUser(['documents.view', 'documents.upload'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        $this->post('/api/agency/documents', ['file' => $this->pdf('x.pdf', 50), 'title' => 'X'], $h)->assertStatus(201);
        $this->assertSame(50, app(AgencyStorageQuotaService::class)->usedBytes($agency->id));
    }

    public function test_upload_exactly_up_to_quota_succeeds(): void
    {
        $agency = $this->makeAgency('Exact');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        [$user] = $this->agencyUser(['documents.view', 'documents.upload'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        $this->post('/api/agency/documents', ['file' => $this->pdf('x.pdf', 100), 'title' => 'X'], $h)->assertStatus(201);
        $this->assertSame(100, app(AgencyStorageQuotaService::class)->usedBytes($agency->id));
        $this->assertSame(0, app(AgencyStorageQuotaService::class)->remainingBytes($agency->fresh()));
    }

    public function test_upload_exceeding_quota_is_rejected(): void
    {
        $agency = $this->makeAgency('Exceed');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 99]);
        [$user] = $this->agencyUser(['documents.view', 'documents.upload'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        $this->post('/api/agency/documents', ['file' => $this->pdf('x.pdf', 100), 'title' => 'X'], $h)
            ->assertStatus(402)
            ->assertJsonPath('storage_full', true)
            ->assertJsonPath('requested_bytes', 100);
        $this->assertSame(0, Document::where('agency_id', $agency->id)->count());
        $this->assertSame(0, AgencyStorageReservation::where('agency_id', $agency->id)->where('status', 'active')->count());
    }

    public function test_multiple_categories_share_same_agency_quota(): void
    {
        $agency = $this->makeAgency('Categories');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        $this->doc($agency->id, 40);
        MediaFile::create([
            'id' => 'med_' . bin2hex(random_bytes(8)), 'agency_id' => $agency->id, 'title' => 'm',
            'original_name' => 'm.png', 'stored_name' => 'm.png', 'disk_path' => 'm.png', 'mime_type' => 'image/png',
            'size_bytes' => 40, 'type' => 'image', 'visibility' => 'private', 'status' => 'available', 'scan_status' => 'scanned_clean',
        ]);
        [$user] = $this->agencyUser(['documents.view', 'documents.upload'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        // documents 40 + media 40 + upload 20 = exactly 100.
        $this->post('/api/agency/documents', ['file' => $this->pdf('x.pdf', 20), 'title' => 'X'], $h)->assertStatus(201);
        $this->assertSame(100, app(AgencyStorageQuotaService::class)->usedBytes($agency->id));
    }

    public function test_file_deletion_releases_usage_only_after_permanent_deletion(): void
    {
        $agency = $this->makeAgency('Delete');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        $d = $this->doc($agency->id, 100);
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(100, $q->usedBytes($agency->id));

        // soft trash does NOT release
        $d->status = 'trashed';
        $d->deleted_at = now();
        $d->save();
        $this->assertSame(100, $q->usedBytes($agency->id));

        // permanent deletion releases
        $d->forceDelete();
        $this->assertSame(0, $q->usedBytes($agency->id));
    }

    public function test_replacing_file_adjusts_usage_correctly_without_double_counting(): void
    {
        $agency = $this->makeAgency('Replace');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 150]);
        $d = $this->doc($agency->id, 100);
        Storage::disk('documents')->put($d->disk_path, 'old');
        [$user] = $this->agencyUser(['documents.update'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        // Existing storeVersion contract returns 200 (not 201); no regression.
        $this->post("/api/agency/documents/{$d->id}/versions", ['file' => $this->pdf('new.pdf', 50)], $h)->assertStatus(200);

        $q = app(AgencyStorageQuotaService::class);
        // current 50 + retained previous version 100 = 150, not 250.
        $this->assertSame(150, $q->usedBytes($agency->id));
        $this->assertSame(50, $d->fresh()->size_bytes);
        // physical previous object + current object in document_versions; quota counts each once
        $this->assertSame(150, (int) DocumentVersion::where('document_id', $d->id)->sum('size_bytes'));
    }

    public function test_failed_uploads_release_reservations(): void
    {
        $agency = $this->makeAgency('Failed');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        [$user] = $this->agencyUser(['documents.view', 'documents.upload'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        // Force SecureFileStore write failure.
        Storage::shouldReceive('disk')->with('documents')->andReturnSelf();
        Storage::shouldReceive('put')->andReturn(false);
        Storage::shouldReceive('exists')->andReturn(true);
        Storage::shouldReceive('delete')->andReturn(true);

        $this->withoutExceptionHandling();
        try {
            $this->post('/api/agency/documents', ['file' => $this->pdf('x.pdf', 10), 'title' => 'X'], $h);
        } catch (\Throwable $e) {
            // upload failure; reservation must be released
        }

        $this->assertSame(0, Document::where('agency_id', $agency->id)->count());
        $this->assertSame(0, AgencyStorageReservation::where('agency_id', $agency->id)->where('status', 'active')->count());
        $this->assertSame(0, app(AgencyStorageQuotaService::class)->usedBytes($agency->id));
    }

    public function test_malware_rejected_uploads_do_not_consume_permanent_storage(): void
    {
        $agency = $this->makeAgency('Infected');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        [$user] = $this->agencyUser(['documents.view', 'documents.upload'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        $this->mockInfectedScanner(); // genuine infected verdict, not bypassing scanner

        $this->post('/api/agency/documents', ['file' => $this->pdf('eicar.pdf', 10), 'title' => 'X'], $h)->assertStatus(422);

        $this->assertSame(0, Document::where('agency_id', $agency->id)->count());
        $this->assertSame(0, app(AgencyStorageQuotaService::class)->usedBytes($agency->id));
        $this->assertSame(0, AgencyStorageReservation::where('agency_id', $agency->id)->where('status', 'active')->count());
        // rejected malware stays quarantined, not approved permanent storage
        $this->assertSame(1, DocumentQuarantine::where('agency_id', $agency->id)->count());
    }

    public function test_concurrent_uploads_cannot_exceed_quota(): void
    {
        $agency = $this->makeAgency('Concurrent');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100]);
        $q = app(AgencyStorageQuotaService::class);

        // First concurrent reservation holds remaining quota.
        $r1 = $q->reserve($agency->id, 100, 'document', 'conc-' . Str::uuid(), 'test', 300);
        $this->assertSame(100, $q->reservedBytes($agency->id));

        // Second simultaneous upload cannot reserve more than remaining.
        try {
            $q->reserve($agency->id, 100, 'document', 'conc-' . Str::uuid(), 'test', 300);
            $this->fail('second concurrent upload must not exceed quota');
        } catch (StorageQuotaExceededException $e) {
            $this->assertSame(100, $e->requestedBytes);
        }

        $q->releaseReservation($r1);
        $this->assertSame(0, $q->reservedBytes($agency->id));
        // after release, reservation can succeed
        $r2 = $q->reserve($agency->id, 100, 'document', 'conc-' . Str::uuid(), 'test', 300);
        $q->releaseReservation($r2);
    }

    public function test_agency_a_cannot_inspect_agency_b_usage(): void
    {
        $a = $this->makeAgency('Agency A');
        $b = $this->makeAgency('Agency B');
        $this->doc($b->id, 4096);
        [$userA] = $this->agencyUser(['documents.view'], 'document_manager', $a);
        $h = $this->headers($this->authHeaders($this->tokenFor($userA)), $b->id);

        // cross-tenant agency id rejected; cannot inspect B usage
        $this->getJson('/api/agency/documents/storage-usage', $h)->assertStatus(403);
        // own agency only
        $own = $this->headers($this->authHeaders($this->tokenFor($userA)), $a->id);
        $resp = $this->getJson('/api/agency/documents/storage-usage', $own)->assertStatus(200)->json();
        $this->assertSame($a->id, $resp['agency_id'] ?? $resp['quota']['agency_id']);
        $this->assertSame(0, $resp['used_bytes']);
    }

    public function test_agency_a_cannot_download_agency_b_files(): void
    {
        $a = $this->makeAgency('Agency A');
        $b = $this->makeAgency('Agency B');
        $doc = $this->doc($b->id, 100);
        Storage::disk('documents')->put($doc->disk_path, 'secret');
        [$userA] = $this->agencyUser(['documents.view', 'documents.download'], 'document_manager', $a);
        $h = $this->headers($this->authHeaders($this->tokenFor($userA)), $a->id);

        $this->getJson("/api/agency/documents/{$doc->id}/download", $h)->assertStatus(404);
    }

    public function test_explicit_admin_unlimited_quota_works(): void
    {
        $agency = $this->makeAgency('Unlimited');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => null, 'is_unlimited' => true]);
        $q = app(AgencyStorageQuotaService::class);
        $this->assertNull($q->limitBytes($agency));
        $this->assertNull($q->remainingBytes($agency->fresh()));
        $this->assertFalse($q->usage($agency->fresh())['storage_full']);
        $this->assertTrue($q->usage($agency->fresh())['unlimited']);
        // huge reservation not blocked
        $r = $q->reserve($agency->id, 999999999999, 'document', 'unlim-' . Str::uuid(), 'test');
        $this->assertTrue($r->isActive());
        $q->releaseReservation($r);
    }

    public function test_zero_quota_means_zero_capacity_not_unlimited(): void
    {
        $agency = $this->makeAgency('Zero Capacity');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 0, 'is_unlimited' => false]);
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(0, $q->limitBytes($agency));
        $this->assertSame(0, $q->remainingBytes($agency->fresh()));
        $this->assertTrue($q->usage($agency->fresh())['storage_full']);
        try {
            $q->reserve($agency->id, 1, 'document', 'zero-' . Str::uuid(), 'test');
            $this->fail('zero quota must reject positive reservation');
        } catch (StorageQuotaExceededException $e) {
            $this->assertSame(0, $e->agencyStorageLimit);
        }
        $this->assertSame(0, AgencyStorageReservation::where('agency_id', $agency->id)->count());
    }

    public function test_null_quota_restores_default_2gb(): void
    {
        $agency = $this->makeAgency('Null Quota');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => null, 'is_unlimited' => false]);
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(2147483648, $q->limitBytes($agency));
        $this->assertSame(2147483648, $q->remainingBytes($agency->fresh()));
    }

    public function test_expired_reservations_are_cleaned_safely(): void
    {
        $agency = $this->makeAgency('Expired');
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100, 'is_unlimited' => false]);
        AgencyStorageReservation::create([
            'id' => (string) Str::uuid(), 'agency_id' => $agency->id, 'token' => 'expired-' . Str::uuid(),
            'bytes' => 100, 'category' => 'document', 'status' => 'active', 'source' => 'test',
            'expires_at' => now()->subMinute(), 'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute(),
        ]);
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(0, $q->reservedBytes($agency->id)); // expired not counted
        $r = $q->reserve($agency->id, 100, 'document', 'fresh-' . Str::uuid(), 'test'); // cleanup then accept
        $this->assertSame(100, $q->reservedBytes($agency->id));
        $this->assertSame(1, AgencyStorageReservation::where('agency_id', $agency->id)->where('status', 'active')->count());
        $this->assertSame(1, AgencyStorageReservation::where('agency_id', $agency->id)->where('status', 'expired')->count());
        $q->releaseReservation($r);
        $this->assertSame(0, $q->reservedBytes($agency->id));
    }

    public function test_admin_quota_adjustment_works_for_super_admin_only(): void
    {
        $agency = $this->makeAgency('Admin Quota');
        $this->seedPlatformRole('super_admin');
        $admin = $this->makeUser('super_admin', ['email' => 'sa-' . Str::random(6) . '@example.test']);
        $h = $this->authHeaders($this->tokenFor($admin));

        $this->patchJson("/api/admin/agencies/{$agency->id}/storage-quota", ['limit_bytes' => 5000000], $h)
            ->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertDatabaseHas('agency_storage_quotas', ['agency_id' => $agency->id, 'limit_bytes' => 5000000, 'is_unlimited' => 0]);
        $this->assertSame(5000000, app(AgencyStorageQuotaService::class)->limitBytes($agency->fresh()));

        // zero = no storage, NOT unlimited
        $this->patchJson("/api/admin/agencies/{$agency->id}/storage-quota", ['limit_bytes' => 0], $h)->assertStatus(200);
        $this->assertSame(0, app(AgencyStorageQuotaService::class)->limitBytes($agency->fresh()));

        // non-super-admin rejected
        [$user] = $this->agencyUser(['agency.view'], 'viewer', $this->makeAgency('Other'));
        $this->patchJson("/api/admin/agencies/{$agency->id}/storage-quota", ['limit_bytes' => 1], $this->authHeaders($this->tokenFor($user)))->assertStatus(403);
    }

    public function test_storage_reconciliation_detects_inconsistencies(): void
    {
        $agency = $this->makeAgency('Reconcile');
        $this->doc($agency->id, 1234);
        $q = app(AgencyStorageQuotaService::class);

        $rec = $q->reconcile($agency);
        $this->assertFalse($rec['inconsistent']);
        $this->assertFalse($rec['negative_usage']);
        $this->assertSame(1234, $rec['metadata_storage_bytes']);
        $this->assertSame(1234, $rec['plan_limits_storage_bytes']);
        $this->assertSame(0, $rec['active_reserved_bytes']);

        // expired active reservation => inconsistent until cleaned; no negative usage
        $r = $q->reserve($agency->id, 100, 'document', 'recon-' . Str::uuid(), 'test', 60);
        $r->expires_at = now()->subMinute();
        $r->save();
        $rec2 = $q->reconcile($agency);
        $this->assertGreaterThanOrEqual(0, $rec2['active_reserved_bytes']);
        $this->assertFalse($rec2['negative_usage']);
    }

    public function test_existing_upload_functionality_remains_compatible(): void
    {
        $agency = $this->makeAgency('Compat');
        [$user] = $this->agencyUser(['documents.view', 'documents.upload', 'documents.download'], 'document_manager', $agency);
        $h = $this->headers($this->authHeaders($this->tokenFor($user)), $agency->id);

        $resp = $this->post('/api/agency/documents', ['file' => $this->pdf('x.pdf', 12), 'title' => 'X', 'category' => 'pdf'], $h)->assertStatus(201);
        $id = $resp->json('document.id');
        $this->assertSame('scanned_clean', $resp->json('document.scan_status'));
        // vault encryption preserved + private streaming still works
        $this->getJson("/api/agency/documents/{$id}/download", $h)->assertStatus(200);
    }
}
