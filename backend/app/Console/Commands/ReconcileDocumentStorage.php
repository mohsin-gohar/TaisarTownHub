<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MediaFile;
use App\Services\CloudflareR2Storage;
use App\Services\SecureFileStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Physical object reconciliation for the agency document/media store.
 *
 * The database is the source of truth for metadata; the configured disk
 * (`documents` locally or private `r2`) holds the encrypted bytes. Two kinds
 * of drift are reported:
 *
 *   ORPHAN  — an object exists on disk but no DB row references it
 *             (failed cleanup, interrupted upload, manual copy).
 *   MISSING — a DB row references an object that is not on disk
 *             (lost object, wrong disk switch, storage outage damage).
 *
 * Safety:
 *   - Read-only by default. `--delete` additionally requires `--force`.
 *   - Aborts if the disk is unreachable, so an outage is never reported as
 *     "everything is missing" and never triggers mass deletion.
 *   - Only scans the agency prefix (`agency/` by default); isolated smoke
 *     prefixes are never touched.
 *   - Never decrypts or rewrites an object; only lists keys and deletes
 *     explicitly confirmed orphans.
 */
class ReconcileDocumentStorage extends Command
{
    protected $signature = 'documents:reconcile
        {--disk= : Physical disk to scan (documents|r2). Defaults to the configured agency disk}
        {--prefix=agency : Object key prefix to scan}
        {--delete : Delete orphan objects (requires --force)}
        {--force : Confirm destructive deletion}
        {--sample=25 : Maximum number of keys to print per category}
        {--json : Emit a machine-readable summary}';

    protected $description = 'Report (and optionally delete) orphan objects and missing bytes in the agency file store';

    public function handle(): int
    {
        $disk = (string) $this->option('disk');
        if ($disk === '') {
            $disk = SecureFileStore::resolveDisk('documents');
        }

        if (! in_array($disk, ['documents', 'r2'], true)) {
            $this->error("Unknown disk '{$disk}'. Use documents or r2.");
            return self::FAILURE;
        }

        $prefix = trim((string) $this->option('prefix'), '/');
        $store = new CloudflareR2Storage($disk);

        // A storage outage must never look like "all objects are missing".
        if (! $store->checkConnectivity()) {
            $this->error("Storage disk '{$disk}' is unreachable; reconciliation aborted (nothing deleted).");
            Log::error('documents.reconcile: storage unreachable', ['disk' => $disk]);

            return self::FAILURE;
        }

        $known = $this->knownKeys($disk);
        $objects = $store->listObjectsOrFail($prefix);

        // `listObjects()` collapses failures to []; that would make every known
        // key look missing. Abort instead of reporting (or deleting) on a
        // listing failure.
        if ($objects === null) {
            $this->error("Unable to list storage disk '{$disk}'; reconciliation aborted (nothing deleted).");
            Log::error('documents.reconcile: listing failed', ['disk' => $disk]);

            return self::FAILURE;
        }

        sort($known);
        sort($objects);

        $orphans = array_values(array_diff($objects, $known));
        $missing = array_values(array_diff($known, $objects));

        $summary = [
            'disk' => $disk,
            'prefix' => $prefix,
            'objects' => count($objects),
            'referenced' => count($known),
            'orphans' => count($orphans),
            'missing' => count($missing),
            'deleted' => 0,
            'delete_failures' => 0,
        ];

        if ((bool) $this->option('delete')) {
            if (! (bool) $this->option('force')) {
                $this->error('Refusing to delete without --force. Re-run with --delete --force to confirm.');
                return self::FAILURE;
            }

            foreach ($orphans as $key) {
                if ($store->deleteObject($key)) {
                    $summary['deleted']++;
                } else {
                    $summary['delete_failures']++;
                    $this->warn("Failed to delete orphan: {$key}");
                }
            }
        }

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($summary + [
                'orphan_sample' => array_slice($orphans, 0, (int) $this->option('sample')),
                'missing_sample' => array_slice($missing, 0, (int) $this->option('sample')),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Metric', 'Value'], [
                ['disk', $summary['disk']],
                ['prefix', $summary['prefix']],
                ['objects on disk', $summary['objects']],
                ['referenced in DB', $summary['referenced']],
                ['orphan objects', $summary['orphans']],
                ['missing objects', $summary['missing']],
                ['deleted now', $summary['deleted']],
                ['delete failures', $summary['delete_failures']],
            ]);

            $sample = max(1, (int) $this->option('sample'));
            foreach (['orphans' => $orphans, 'missing' => $missing] as $label => $keys) {
                foreach (array_slice($keys, 0, $sample) as $key) {
                    $this->line(strtoupper(rtrim($label, 's')) . ": {$key}");
                }
                if (count($keys) > $sample) {
                    $this->line(sprintf('... and %d more %s', count($keys) - $sample, $label));
                }
            }
        }

        Log::info('documents.reconcile', $summary);

        if ($summary['delete_failures'] > 0) {
            return self::FAILURE;
        }

        // Non-destructive runs report drift but stay successful; the schedule
        // must not page on every unreferenced object.
        return self::SUCCESS;
    }

    /** @return array<int,string> */
    private function knownKeys(string $disk): array
    {
        $keys = [];

        $push = function (?string $path, ?string $logicalDisk) use (&$keys, $disk): void {
            if ($path === null || $path === '') {
                return;
            }
            $resolved = SecureFileStore::resolveDisk($logicalDisk ?: 'documents');
            if ($resolved !== $disk) {
                return; // e.g. quarantined rows on the local quarantine disk
            }
            $keys[str_replace('\\', '/', trim($path, '/'))] = true;
        };

        Document::withTrashed()
            ->whereNotNull('disk_path')
            ->select(['disk_path', 'storage_disk'])
            ->cursor()
            ->each(fn ($row) => $push($row->disk_path, $row->storage_disk));

        DocumentVersion::query()
            ->whereNotNull('disk_path')
            ->select(['disk_path', 'storage_disk'])
            ->cursor()
            ->each(fn ($row) => $push($row->disk_path, $row->storage_disk));

        // Media rows have no per-row disk column: they always use the logical
        // `documents` disk, which resolveDisk() maps to the configured backend.
        MediaFile::withTrashed()
            ->whereNotNull('disk_path')
            ->select(['disk_path'])
            ->cursor()
            ->each(fn ($row) => $push($row->disk_path, 'documents'));

        return array_keys($keys);
    }
}
