import { useEffect, useState } from 'react';
import { api } from '../services/api';
import { FALLBACK_SECTOR_OPTIONS, normalizeSectorOptions, type SectorOption } from '../utils/sectorOptions';

/**
 * Shared sector catalogue for public search and agency registration forms.
 * Admin-created active sectors appear on the next page load without a frontend
 * code change. Falls back to the legacy/public list when the API is unavailable.
 */
export function useSectorOptions(): SectorOption[] {
  const [sectors, setSectors] = useState<SectorOption[]>(FALLBACK_SECTOR_OPTIONS);

  useEffect(() => {
    let mounted = true;

    void api.getLocations().then((payload) => {
      if (mounted) setSectors(normalizeSectorOptions(payload));
    });

    return () => {
      mounted = false;
    };
  }, []);

  return sectors;
}
