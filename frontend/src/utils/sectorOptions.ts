export interface SectorOption {
  name: string;
  phase: string | null;
}

/**
 * Safe fallback for the public forms if the locations API is temporarily
 * unavailable. The live list is always preferred when the API returns active
 * sector records.
 */
export const FALLBACK_SECTOR_OPTIONS: SectorOption[] = [
  'Sector 63',
  'Sector 65',
  'Sector 72',
  'Sector 73',
  'Sector 74',
  'Sector 76',
  'Sector 79',
  'Sector 80',
  'Sector 81',
  'Sector 88',
  'Sector 70-D',
  'Sector 71',
  'Sector 50',
  'Sector 30-A',
  'Sector 40',
  'Sector 77',
  'Sector 84',
  'Sector 85',
  'Sector 64',
  'Sector 78',
].map((name) => ({ name, phase: null }));

/**
 * Normalize GET /locations into a unique list suitable for all sector
 * dropdowns. The endpoint already filters inactive/soft-deleted sectors.
 */
export function normalizeSectorOptions(payload: unknown): SectorOption[] {
  if (!payload || typeof payload !== 'object') {
    return FALLBACK_SECTOR_OPTIONS;
  }

  const sectors = (payload as { sectors?: unknown }).sectors;
  if (!Array.isArray(sectors)) {
    return FALLBACK_SECTOR_OPTIONS;
  }

  const byName = new Map<string, SectorOption>();
  for (const item of sectors) {
    if (!item || typeof item !== 'object') continue;

    const record = item as { name?: unknown; phase?: unknown };
    const name = typeof record.name === 'string' ? record.name.trim() : '';
    if (!name) continue;

    const key = name.toLocaleLowerCase();
    if (byName.has(key)) continue;

    const phase = typeof record.phase === 'string' && record.phase.trim()
      ? record.phase.trim()
      : null;
    byName.set(key, { name, phase });
  }

  return byName.size > 0 ? Array.from(byName.values()) : FALLBACK_SECTOR_OPTIONS;
}
