<?php

namespace App\Support;

class TaiserTownPhases
{
    /** Canonical phase labels used by the product. */
    public const PHASE_1 = 'Phase 1';
    public const PHASE_2 = 'Phase 2';
    public const PHASE_3 = 'Phase 3';

    public const CANONICAL = [self::PHASE_1, self::PHASE_2, self::PHASE_3];

    /**
     * Compare sector names independently of the optional "Sector " prefix,
     * casing and repeated whitespace ("70-D" === "Sector 70-D").
     */
    public static function normalizeSectorName(string $name): string
    {
        $value = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);
        $value = preg_replace('/^sector\s+/i', '', $value) ?? $value;

        return mb_strtolower($value);
    }

    /**
     * Resolve a sector by its display name. Registration only accepts active
     * sectors; property validation also checks inactive rows so a known
     * cross-phase sector cannot bypass the guard by being deactivated.
     */
    public static function findSector(?string $name, bool $activeOnly = true): ?\App\Models\Sector
    {
        $needle = self::normalizeSectorName((string) $name);
        if ($needle === '') {
            return null;
        }

        $query = \App\Models\Sector::query()
            ->whereNull('deleted_at');

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query
            ->get(['id', 'name', 'phase'])
            ->first(fn ($sector) => self::normalizeSectorName($sector->name) === $needle);
    }

    /**
     * Validate an optional phase + sector focus pair (agency registration).
     * Returns a user-facing error message, or null when the selection is valid.
     * Legacy free-text sectors stay accepted while the catalogue is empty, and
     * an unassigned sector cannot be proven to be cross-phase.
     */
    public static function selectionError(?string $sectorFocus, ?string $phase): ?string
    {
        $rawPhase = trim((string) $phase);
        $normalizedPhase = self::normalize($phase);

        if ($rawPhase !== '' && !self::isCanonical($normalizedPhase)) {
            return 'Phase must be one of: Phase 1, Phase 2, Phase 3 / New Balloting.';
        }

        $focus = trim((string) $sectorFocus);
        if ($focus === '' || $focus === 'All Sectors') {
            return null;
        }

        $sector = self::findSector($focus);
        if ($sector === null) {
            // No active catalogue yet: preserve legacy free-text registration.
            if (!\App\Models\Sector::query()->where('is_active', true)->exists()) {
                return null;
            }

            return 'Selected sector is invalid.';
        }

        if ($normalizedPhase !== null && $sector->phase !== null && !self::matches($sector->phase, $normalizedPhase)) {
            return 'Selected sector does not belong to selected phase.';
        }

        return null;
    }

    public static function normalize(?string $phase): ?string
    {
        if ($phase === null) {
            return null;
        }
        $value = trim($phase);
        if ($value === '') {
            return null;
        }

        $lower = mb_strtolower($value);
        $compact = preg_replace('/\s+/', ' ', $lower) ?? $lower;

        if ($compact === 'phase 1' || $compact === '1') {
            return self::PHASE_1;
        }
        if ($compact === 'phase 2' || $compact === '2') {
            return self::PHASE_2;
        }
        if (
            $compact === 'phase 3'
            || $compact === '3'
            || $compact === 'new balloting'
            || $compact === 'phase 3 / new balloting'
            || $compact === 'phase 3/new balloting'
            || $compact === 'phase 3 - new balloting'
            || str_contains($compact, 'new balloting')
        ) {
            return self::PHASE_3;
        }

        return $value;
    }

    public static function isCanonical(?string $phase): bool
    {
        $normalized = self::normalize($phase);
        return $normalized !== null && in_array($normalized, self::CANONICAL, true);
    }

    public static function matches(?string $sectorPhase, ?string $requestedPhase): bool
    {
        $a = self::normalize($sectorPhase);
        $b = self::normalize($requestedPhase);
        if ($a === null || $b === null) {
            return false;
        }
        return $a === $b;
    }

    public static function label(string $phase): string
    {
        $normalized = self::normalize($phase);
        if ($normalized === self::PHASE_3) {
            return 'Phase 3 / New Balloting';
        }
        return $normalized ?? $phase;
    }
}
