<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Backfill the authoritative Taisar Town phase for the known sectors.
 *
 * Safety rules:
 *  - additive only: an existing non-empty phase is never overwritten;
 *  - soft-deleted sectors are never restored or modified;
 *  - missing canonical sectors are created, but a soft-deleted name/slug is
 *    left alone rather than duplicated;
 *  - Sector 88 is deliberately absent until the production database confirms
 *    its phase. It must stay unassigned here.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const PHASE_SECTORS = [
        'Phase 1' => ['70-D', '71', '72', '50', '30-A', '40'],
        'Phase 2' => ['63', '64', '65', '77', '78'],
        'Phase 3' => ['84', '85'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('sectors')) {
            return;
        }

        $now = now();

        // Normalize the optional "Sector " prefix, casing and repeated spaces
        // so "70-D", "sector 70-d" and "Sector 70-D" resolve to one row.
        $normalize = static function (string $name): string {
            $value = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);
            $value = preg_replace('/^sector\s+/i', '', $value) ?? $value;

            return mb_strtolower($value);
        };

        $allSectors = DB::table('sectors')->get(['id', 'name', 'slug', 'phase', 'deleted_at']);
        $activeByName = [];
        $knownNames = [];
        $knownSlugs = [];
        $knownIds = [];

        foreach ($allSectors as $sector) {
            $knownSlugs[(string) $sector->slug] = true;
            $knownIds[(string) $sector->id] = true;
            $normalizedName = $normalize((string) $sector->name);
            $knownNames[$normalizedName] = true;

            if ($sector->deleted_at !== null) {
                continue;
            }

            $activeByName[$normalizedName][] = $sector;
        }

        $sort = 0;

        foreach (self::PHASE_SECTORS as $phase => $sectorNumbers) {
            foreach ($sectorNumbers as $number) {
                $sort++;
                $displayName = 'Sector ' . $number;
                $key = $normalize($displayName);
                $matches = $activeByName[$key] ?? [];

                if ($matches !== []) {
                    foreach ($matches as $sector) {
                        if ($sector->phase === null || trim((string) $sector->phase) === '') {
                            DB::table('sectors')
                                ->where('id', $sector->id)
                                ->whereNull('deleted_at')
                                ->where(function ($query): void {
                                    $query->whereNull('phase')->orWhere('phase', '');
                                })
                                ->update([
                                    'phase' => $phase,
                                    'updated_at' => $now,
                                ]);
                        }
                    }

                    continue;
                }

                $slug = Str::slug($displayName);

                // A soft-deleted (or otherwise colliding) name/slug is left
                // untouched: creating a duplicate would split production data.
                if (isset($knownNames[$key]) || isset($knownSlugs[$slug])) {
                    continue;
                }

                $id = 'sec_' . substr(sha1('canonical|' . $slug), 0, 16);
                if (isset($knownIds[$id])) {
                    $id = 'sec_' . substr(sha1('canonical|' . $slug . '|' . $phase), 0, 16);
                }

                DB::table('sectors')->insertOrIgnore([
                    'id' => $id,
                    'name' => $displayName,
                    'slug' => $slug,
                    'phase' => $phase,
                    'description' => null,
                    'sort_order' => $sort,
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $knownSlugs[$slug] = true;
                $knownIds[$id] = true;
                $activeByName[$key] = [(object) [
                    'id' => $id,
                    'name' => $displayName,
                    'slug' => $slug,
                    'phase' => $phase,
                    'deleted_at' => null,
                ]];
            }
        }
    }

    /** Phase assignments are data, not schema: a rollback must not erase them. */
    public function down(): void
    {
        // Intentionally a no-op.
    }
};
