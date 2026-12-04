<?php

namespace App\Console\Commands;

use App\Models\Agency;
use App\Services\AgencyStorageQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Storage quota reconciliation.
 *
 * Two independent code paths account for agency bytes:
 *   - AgencyStorageQuotaService::usedBreakdown()
 *   - PlanLimits::usage()['storage_bytes']
 *
 * They must agree. A non-zero delta means one path missed (or double counted)
 * bytes, which would let an agency exceed its 2GB quota or be wrongly blocked.
 * This command reports that drift per agency; it never mutates file metadata.
 *
 * `over_quota` (usage + active reservations above the effective limit) can be
 * legitimate after an administrator lowers a limit, so it is reported but does
 * not fail the run. Accounting DRIFT does fail, so a scheduled run alerts.
 */
class ReconcileAgencyStorage extends Command
{
    protected $signature = 'storage:reconcile-quotas
        {--agency= : Only reconcile a single agency id}
        {--json : Emit a machine-readable summary}';

    protected $description = 'Detect drift between the two agency storage-accounting paths and report over-quota agencies';

    public function handle(AgencyStorageQuotaService $quota): int
    {
        $agencyId = (string) $this->option('agency');

        $query = Agency::query()->orderBy('id');
        if ($agencyId !== '') {
            $query->whereKey($agencyId);
        }

        $agencies = $query->cursor();
        $rows = [];
        $drift = 0;
        $overQuota = 0;
        $checked = 0;

        foreach ($agencies as $agency) {
            $result = $quota->reconcile($agency);
            $delta = $result['metadata_storage_bytes'] - $result['plan_limits_storage_bytes'];

            if ($delta !== 0) {
                $drift++;
            }
            if ($result['over_quota']) {
                $overQuota++;
            }
            $checked++;

            $rows[] = [
                'agency_id' => $agency->id,
                'used_bytes' => $result['metadata_storage_bytes'],
                'plan_usage_bytes' => $result['plan_limits_storage_bytes'],
                'delta_bytes' => $delta,
                'reserved_bytes' => $result['active_reserved_bytes'],
                'limit_bytes' => $result['limit_bytes'] ?? 'unlimited',
                'over_quota' => $result['over_quota'] ? 'yes' : 'no',
            ];
        }

        $summary = [
            'checked' => $checked,
            'drift' => $drift,
            'over_quota' => $overQuota,
        ];

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($summary + ['agencies' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(
                ['agency_id', 'used', 'plan_usage', 'delta', 'reserved', 'limit', 'over'],
                array_map(fn ($r) => [
                    $r['agency_id'], $r['used_bytes'], $r['plan_usage_bytes'], $r['delta_bytes'],
                    $r['reserved_bytes'], $r['limit_bytes'], $r['over_quota'],
                ], $rows),
            );
            $this->line(sprintf(
                'checked=%d drift=%d over_quota=%d',
                $checked,
                $drift,
                $overQuota,
            ));
        }

        Log::info('storage.reconcile', $summary);

        return $drift > 0 ? self::FAILURE : self::SUCCESS;
    }
}
