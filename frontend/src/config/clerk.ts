/**
 * Clerk configuration — build-time, gated by VITE_CLERK_PUBLISHABLE_KEY.
 *
 * When the publishable key is missing, Clerk integration is inactive and the
 * app falls back to Sanctum-only authentication. No runtime secrets are
 * embedded here; all values come from Vite env at build time.
 */
export const CLERK_PUBLISHABLE_KEY: string = String(
  typeof import.meta !== 'undefined'
    ? (import.meta as { env?: Record<string, string> }).env?.VITE_CLERK_PUBLISHABLE_KEY
    : undefined
) || '';

export const CLERK_INTEGRATION_ACTIVE: boolean = CLERK_PUBLISHABLE_KEY !== '';

// Clerk sign-in URL used by the Clerk <SignIn /> component when active.
export const CLERK_SIGN_IN_URL: string = String(
  typeof import.meta !== 'undefined'
    ? (import.meta as { env?: Record<string, string> }).env?.VITE_CLERK_SIGN_IN_URL
    : undefined
) || '/login';

// Clerk sign-up URL used by the Clerk <SignUp /> component when active.
export const CLERK_SIGN_UP_URL: string = String(
  typeof import.meta !== 'undefined'
    ? (import.meta as { env?: Record<string, string> }).env?.VITE_CLERK_SIGN_UP_URL
    : undefined
) || '/register';

// After-sign-in / after-sign-up redirect.
export const CLERK_AFTER_SIGN_IN_URL: string = String(
  typeof import.meta !== 'undefined'
    ? (import.meta as { env?: Record<string, string> }).env?.VITE_CLERK_AFTER_SIGN_IN_URL
    : undefined
) || '/';

// Clerk JWT template for backend verification (optional).
export const CLERK_JWT_TEMPLATE: string | undefined =
  typeof import.meta !== 'undefined'
    ? (import.meta as { env?: Record<string, string> }).env?.VITE_CLERK_JWT_TEMPLATE
    : undefined;
