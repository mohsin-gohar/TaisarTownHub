import { useCallback, useEffect, useState } from 'react';
import { api } from '../services/api';
import { normalizeSectorOptions, type SectorOption } from '../utils/sectorOptions';

export interface SectorCatalogue {
  sectors: SectorOption[];
  loading: boolean;
  error: string | null;
  reload: () => void;
}

/**
 * Shared, DB-backed sector catalogue for public search and every
 * registration/listing form. Admin-created active sectors appear on the next
 * page load without a frontend code change.
 *
 * There is no hard-coded fallback: unavailable API data is reported through
 * `error` so the form can explain that the catalogue cannot be loaded instead
 * of showing phase assignments that are not in the database.
 */
export function useSectorOptions(): SectorCatalogue {
  const [sectors, setSectors] = useState<SectorOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);

    void api.getLocations().then((payload) => {
      if (!active) return;

      if (payload === null) {
        setSectors([]);
        setError('Sector list is temporarily unavailable.');
      } else {
        setSectors(normalizeSectorOptions(payload));
      }
      setLoading(false);
    });

    return () => {
      active = false;
    };
  }, [version]);

  const reload = useCallback(() => setVersion((value) => value + 1), []);

  return { sectors, loading, error, reload };
}
