import React, { useEffect, useRef } from 'react';
import { useAuth, useClerk } from '@clerk/react';
import { CLERK_INTEGRATION_ACTIVE } from '../config/clerk';
import { useApp } from '../context/AppContext';
import { setClerkSignOutHandler } from './clerkSession';

export const ClerkSessionBridge: React.FC = () => {
  const { isLoaded, isSignedIn } = useAuth();
  const { signOut } = useClerk();
  const { refreshSession, isAdminAuthenticated } = useApp();
  const wasSignedInRef = useRef(false);
  const refreshRef = useRef(refreshSession);
  refreshRef.current = refreshSession;

  // Expose Clerk sign-out to the shared AppContext logout action.
  useEffect(() => {
    if (!CLERK_INTEGRATION_ACTIVE) return;

    setClerkSignOutHandler(() => signOut());
    return () => setClerkSignOutHandler(null);
  }, [signOut]);

  useEffect(() => {
    if (!CLERK_INTEGRATION_ACTIVE || !isLoaded) return;

    if (isSignedIn) {
      wasSignedInRef.current = true;
      void refreshRef.current();
      return;
    }

    if (wasSignedInRef.current && !isSignedIn) {
      wasSignedInRef.current = false;
      // Clerk session ended; refresh will clear if no Sanctum token remains.
      void refreshRef.current();
    }
  }, [isLoaded, isSignedIn]);

  // Avoid unused warning in some TS configs; value is read by AppContext state.
  void isAdminAuthenticated;

  return null;
};
