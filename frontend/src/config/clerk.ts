export const CLERK_AUTH_ENABLED = String(import.meta.env.VITE_CLERK_AUTH_ENABLED ?? '').toLowerCase() === 'true';
export const CLERK_PUBLISHABLE_KEY = String(import.meta.env.VITE_CLERK_PUBLISHABLE_KEY ?? '').trim();
export const CLERK_INTEGRATION_ACTIVE = CLERK_AUTH_ENABLED && CLERK_PUBLISHABLE_KEY.length > 0;
