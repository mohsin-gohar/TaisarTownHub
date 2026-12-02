/**
 * Clerk configuration — build-time, gated by VITE_CLERK_PUBLISHABLE_KEY.
 *
 * When the publishable key is missing, Clerk integration is inactive and the
 * app falls back to Sanctum-only authentication. No runtime secrets are
 * embedded here; all values come from Vite env at build time.
 */
const readEnv = (key: string): string => {
  if (typeof import.meta === 'undefined') return '';
  const value = (import.meta as { env?: Record<string, string> }).env?.[key];
  if (typeof value !== 'string') return '';
  const trimmed = value.trim();
  if (!trimmed || trimmed === 'undefined' || trimmed === 'null') return '';
  return trimmed;
};

export const CLERK_PUBLISHABLE_KEY: string = readEnv('VITE_CLERK_PUBLISHABLE_KEY');

export const CLERK_INTEGRATION_ACTIVE: boolean = CLERK_PUBLISHABLE_KEY !== '';

// Clerk sign-in URL used by the Clerk <SignIn /> component when active.
export const CLERK_SIGN_IN_URL: string = readEnv('VITE_CLERK_SIGN_IN_URL') || '/login';

// Clerk sign-up URL used by the Clerk <SignUp /> component when active.
export const CLERK_SIGN_UP_URL: string = readEnv('VITE_CLERK_SIGN_UP_URL') || '/register';

// After-sign-in / after-sign-up redirect.
export const CLERK_AFTER_SIGN_IN_URL: string = readEnv('VITE_CLERK_AFTER_SIGN_IN_URL') || '/';

// Clerk JWT template for backend verification (optional).
export const CLERK_JWT_TEMPLATE: string | undefined = readEnv('VITE_CLERK_JWT_TEMPLATE') || undefined;
