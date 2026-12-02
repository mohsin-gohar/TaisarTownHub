import { CLERK_INTEGRATION_ACTIVE } from '../config/clerk';

/**
 * Bridge between the React app and Clerk's client SDK.
 *
 * Clerk hooks are only usable inside a <ClerkProvider>, so the provider tree
 * registers an imperative sign-out handler here. The shared AppContext can
 * then end a Clerk session without importing Clerk itself (and without
 * breaking builds where Clerk is disabled).
 */
type ClerkSignOutHandler = () => Promise<void>;

let signOutHandler: ClerkSignOutHandler | null = null;

export function setClerkSignOutHandler(handler: ClerkSignOutHandler | null): void {
  signOutHandler = handler;
}

export async function signOutClerkIfActive(): Promise<void> {
  if (!CLERK_INTEGRATION_ACTIVE || !signOutHandler) return;
  try {
    await signOutHandler();
  } catch {
    // A failed remote sign-out must not keep local private data visible; the
    // caller clears the local session regardless.
  }
}
