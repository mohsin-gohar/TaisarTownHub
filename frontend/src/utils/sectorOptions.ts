export interface SectorOption {
  name: string;
  phase: string | null;
}

export const PHASE_OPTIONS = [
  { value: 'Phase 1', label: 'Phase 1' },
  { value: 'Phase 2', label: 'Phase 2' },
  { value: 'Phase 3', label: 'Phase 3 / New Balloting' },
] as const;

export type CanonicalPhase = (typeof PHASE_OPTIONS)[number]['value'];

/**
 * Normalize the many legacy phase spellings to the three canonical values.
 * Returns null when the value is not a recognised phase.
 */
export function normalizePhase(phase: unknown): CanonicalPhase | null {
  if (typeof phase !== 'string') return null;
  const value = phase.trim().toLowerCase().replace(/\s+/g, ' ');
  if (value === 'phase 1' || value === '1') return 'Phase 1';
  if (value === 'phase 2' || value === '2') return 'Phase 2';
  if (
    value === 'phase 3' ||
    value === '3' ||
    value === 'new balloting' ||
    value.includes('new balloting') ||
    value === 'phase 3 / new balloting'
  ) {
    return 'Phase 3';
  }
  return null;
}

export function phaseLabel(phase: unknown): string {
  const normalized = normalizePhase(phase);
  if (normalized === 'Phase 3') return 'Phase 3 / New Balloting';
  return normalized ?? '';
}

/**
 * Sectors are phase-scoped. Until a canonical phase is selected the sector
 * control must stay disabled, so an unselected/invalid phase yields no options
 * rather than the whole catalogue.
 */
export function sectorsForPhase(sectors: SectorOption[], phase: unknown): SectorOption[] {
  const normalized = normalizePhase(phase);
  if (!normalized) return [];
  return sectors.filter((sector) => normalizePhase(sector.phase) === normalized);
}

/**
 * Normalize GET /locations into a unique list for every sector dropdown.
 *
 * This is intentionally the only sector source: there is no hard-coded
 * fallback list, because stale client-side phases silently disagree with the
 * admin-managed database. Missing/unavailable API data yields an empty list and
 * the calling form shows its "unavailable" state.
 */
export function normalizeSectorOptions(payload: unknown): SectorOption[] {
  if (!payload || typeof payload !== 'object') {
    return [];
  }

  const sectors = (payload as { sectors?: unknown }).sectors;
  if (!Array.isArray(sectors)) {
    return [];
  }

  const byName = new Map<string, SectorOption>();
  for (const item of sectors) {
    if (!item || typeof item !== 'object') continue;

    const record = item as { name?: unknown; phase?: unknown };
    const name = typeof record.name === 'string' ? record.name.trim() : '';
    if (!name) continue;

    const key = name.toLocaleLowerCase();
    if (byName.has(key)) continue;

    const phase = normalizePhase(record.phase);
    byName.set(key, { name, phase });
  }

  return Array.from(byName.values());
}
