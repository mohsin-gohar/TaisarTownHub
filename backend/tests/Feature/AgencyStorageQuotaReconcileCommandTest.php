<?php

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/**
 * `storage:reconcile-quotas` compares the two independent storage-accounting
 * code paths. With consistent metadata the delta must be zero.
 */
class AgencyStorageQuotaReconcileCommandTest extends EnterpriseTestCase
{
    public function test_it_reports_no_drift_for_a_consistent_agency(): void
    {
        $agency = $this->makeAgency();

        Document::create([
            'id' => 'doc_' . Str::random(12),
            'agency_id' => $agency->id,
            'category' => 'other',
            'title' => 'Quota reconcile test',
            'original_name' => 'test.pdf',
            'stored_name' => 'test.pdf',
            'disk_path' => "agency/{$agency->id}/documents/2026/12/test.pdf",
            'storage_disk' => 'documents',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'version' => 1,
            'status' => 'active',
        ]);

        $exit = Artisan::call('storage:reconcile-quotas', [
            '--agency' => $agency->id,
            '--json' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('"checked": 1', $output);
        $this->assertStringContainsString('"drift": 0', $output);
        $this->assertStringContainsString($agency->id, $output);
    }
}
