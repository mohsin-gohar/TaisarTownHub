/**
 * Base-path routing helpers.
 *
 * Vite's `base` is the single source of truth. Production builds use '/' and
 * these helpers are no-ops. Staging builds set VITE_BASE_PATH=/staging/, so
 * runtime `window.location.pathname` values include that prefix and must be
 * stripped before the app's route table sees them, while generated URLs must
 * include it.
 */
const rawBase =
  typeof import.meta !== 'undefined' && import.meta.env && import.meta.env.BASE_URL
    ? (import.meta.env.BASE_URL as string)
    : '/';

export const BASE_PATH = rawBase === '/' ? '' : rawBase.replace(/\/+$/, '');

export function stripBase(pathname: string): string {
  if (!BASE_PATH) return pathname;
  if (pathname === BASE_PATH) return '/';
  if (pathname.startsWith(`${BASE_PATH}/`)) return pathname.slice(BASE_PATH.length);
  return pathname;
}

export function withBase(path: string): string {
  if (!BASE_PATH) return path;
  const normalized = path.startsWith('/') ? path : `/${path}`;
  return `${BASE_PATH}${normalized}`;
}
