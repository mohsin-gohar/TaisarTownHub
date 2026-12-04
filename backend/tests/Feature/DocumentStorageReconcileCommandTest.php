<?php

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * `documents:reconcile` physical-vs-metadata reconciliation.
 *
 * Uses Storage::fake('r2') and the opt-in R2 backend config; no Cloudflare
 * credentials or live bucket are involved.
 */
class DocumentStorageReconcileCommandTest extends EnterpriseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        Storage::fake('quarantine');
        Storage::fake('r2');

        config(['filesystems.agency_documents_disk' => 'r2']);
    }

    private function makeDocument(string $agencyId, string $diskPath): Document
    {
        return Document::create([
            'id' => 'doc_' . Str::random(12),
            'agency_id' => $agencyId,
            'category' => 'other',
            'title' => 'Reconcile test',
            'original_name' => 'test.pdf',
            'stored_name' => basename($diskPath),
            'disk_path' => $diskPath,
            'storage_disk' => 'documents',
            'mime_type' => 'application/pdf',
            'size_bytes' => 4,
            'version' => 1,
            'status' => 'active',
        ]);
    }

    public function test_it_reports_orphans_and_missing_objects_without_deleting(): void
    {
        $agency = $this->makeAgency();

        $knownKey = "agency/{$agency->id}/documents/2026/12/known.pdf";
        $orphanKey = "agency/{$agency->id}/documents/2026/12/orphan.pdf";
        $missingKey = "agency/{$agency->id}/documents/2026/12/missing.pdf";

        Storage::disk('r2')->put($knownKey, 'known');
        Storage::disk('r2')->put($orphanKey, 'orphan');

        $this->makeDocument($agency->id, $knownKey);
        $this->makeDocument($agency->id, $missingKey);

        $exit = Artisan::call('documents:reconcile', ['--disk' => 'r2', '--json' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('"orphans": 1', $output);
        $this->assertStringContainsString('"missing": 1', $output);
        $this->assertStringContainsString($orphanKey, $output);
        $this->assertStringContainsString($missingKey, $output);

        // Nothing deleted without --delete --force.
        Storage::disk('r2')->assertExists($orphanKey);
        Storage::disk('r2')->assertExists($knownKey);
    }

    public function test_delete_requires_force_and_only_removes_orphans(): void
    {
        $agency = $this->makeAgency();

        $knownKey = "agency/{$agency->id}/documents/2026/12/known.pdf";
        $orphanKey = "agency/{$agency->id}/documents/2026/12/orphan.pdf";

        Storage::disk('r2')->put($knownKey, 'known');
        Storage::disk('r2')->put($orphanKey, 'orphan');
        $this->makeDocument($agency->id, $knownKey);

        $exit = Artisan::call('documents:reconcile', ['--disk' => 'r2', '--delete' => true]);
        $this->assertSame(1, $exit, Artisan::output());
        Storage::disk('r2')->assertExists($orphanKey);

        $exit = Artisan::call('documents:reconcile', [
            '--disk' => 'r2',
            '--delete' => true,
            '--force' => true,
        ]);
        $this->assertSame(0, $exit, Artisan::output());
        Storage::disk('r2')->assertMissing($orphanKey);
        Storage::disk('r2')->assertExists($knownKey);
    }

    public function test_it_ignores_objects_outside_the_agency_prefix(): void
    {
        $agency = $this->makeAgency();

        Storage::disk('r2')->put('__tth_r2_smoke__/harmless.txt', 'smoke');
        $this->makeDocument($agency->id, "agency/{$agency->id}/documents/2026/12/known.pdf");
        Storage::disk('r2')->put("agency/{$agency->id}/documents/2026/12/known.pdf", 'known');

        $exit = Artisan::call('documents:reconcile', ['--disk' => 'r2', '--json' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('"orphans": 0', $output);
        $this->assertStringContainsString('"missing": 0', $output);
        $this->assertStringNotContainsString('__tth_r2_smoke__', $output);
    }

    public function test_it_aborts_when_listing_fails_instead_of_reporting_all_missing(): void
    {
        $agency = $this->makeAgency();
        $this->makeDocument($agency->id, "agency/{$agency->id}/documents/2026/12/known.pdf");

        // Reachable disk (exists() works) but listing fails. Without the
        // explicit guard every referenced object would be reported missing.
        $real = Storage::disk('r2');
        Storage::set('r2', new class($real) extends \Illuminate\Filesystem\FilesystemAdapter
        {
            public function __construct(private $real) {}

            public function exists($path)
            {
                return $this->real->exists($path);
            }

            public function files($directory = null, $recursive = false)
            {
                throw new \RuntimeException('simulated listing failure');
            }
        });

        $exit = Artisan::call('documents:reconcile', ['--disk' => 'r2', '--json' => true]);
        $output = Artisan::output();

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('Unable to list', $output);
        $this->assertStringNotContainsString('"missing":', $output);
    }
}
