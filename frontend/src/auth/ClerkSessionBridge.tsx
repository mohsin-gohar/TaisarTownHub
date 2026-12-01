import React, { useEffect, useRef } from 'react';
import { useAuth } from '@clerk/react';
import { CLERK_INTEGRATION_ACTIVE } from '../config/clerk';
import { useApp } from '../context/AppContext';

export const ClerkSessionBridge: React.FC = () => {
  const { isLoaded, isSignedIn } = useAuth();
  const { refreshSession, isAdminAuthenticated } = useApp();
  const wasSignedInRef = useRef(false);
  const refreshRef = useRef(refreshSession);
  refreshRef.current = refreshSession;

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
