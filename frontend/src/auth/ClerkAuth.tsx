import React, { useEffect } from 'react';
import { ClerkProvider, useAuth } from '@clerk/react';
import { CLERK_INTEGRATION_ACTIVE, CLERK_PUBLISHABLE_KEY } from '../config/clerk';
import { getSanctumToken, setApiTokenProvider } from '../services/api';

/**
 * Stage 2 bridge: resolve Clerk session tokens at request time for API calls.
 * Clerk tokens are never persisted to sessionStorage. If no Clerk token exists,
 * the existing Sanctum tth_token flow remains available as fallback.
 */
const ClerkTokenBridge: React.FC = () => {
  const { getToken, isLoaded } = useAuth();

  useEffect(() => {
    if (!CLERK_INTEGRATION_ACTIVE) return;

    setApiTokenProvider(async () => {
      try {
        const clerkToken = await getToken();
        if (clerkToken) return clerkToken;
      } catch {
        // Fall back to Sanctum token below.
      }
      return getSanctumToken();
    });

    return () => {
      setApiTokenProvider(null);
    };
  }, [getToken, isLoaded]);

  return null;
};

export const ClerkFeatureProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  if (!CLERK_INTEGRATION_ACTIVE) {
    return <>{children}</>;
  }

  return (
    <ClerkProvider publishableKey={CLERK_PUBLISHABLE_KEY}>
      <ClerkTokenBridge />
      {children}
    </ClerkProvider>
  );
};

export const isClerkAuthEnabled = (): boolean => CLERK_INTEGRATION_ACTIVE;
