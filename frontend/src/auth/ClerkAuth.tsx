import React, { lazy, Suspense, useEffect, useState } from 'react';
import { CLERK_INTEGRATION_ACTIVE, CLERK_PUBLISHABLE_KEY } from '../config/clerk';
import { getSanctumToken, setApiTokenProvider } from '../services/api';

// Lazy-load Clerk components so Vite doesn't bundle them when Clerk is disabled.
const ClerkProvider = lazy(() =>
  import('@clerk/react').then((m) => ({ default: m.ClerkProvider }))
);
const ClerkTokenBridgeInner = lazy(() =>
  import('@clerk/react').then((m) => {
    const { useAuth } = m;
    // Wrap in a component that uses the hook
    const Bridge: React.FC = () => {
      const { getToken } = useAuth();
      const [tokenProviderSet, setTokenProviderSet] = useState(false);

      useEffect(() => {
        if (!CLERK_INTEGRATION_ACTIVE || tokenProviderSet) return;

        setApiTokenProvider(async () => {
          try {
            const clerkToken = await getToken();
            if (clerkToken) return clerkToken;
          } catch {
            // Fall back to Sanctum token below.
          }
          return getSanctumToken();
        });
        setTokenProviderSet(true);

        return () => {
          setApiTokenProvider(null);
          setTokenProviderSet(false);
        };
      }, [getToken, CLERK_INTEGRATION_ACTIVE, tokenProviderSet]);

      return null;
    };
    return { default: Bridge };
  })
);

export const ClerkFeatureProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  if (!CLERK_INTEGRATION_ACTIVE) {
    return <>{children}</>;
  }

  return (
    <Suspense fallback={<>{children}</>}>
      <ClerkProvider publishableKey={CLERK_PUBLISHABLE_KEY}>
        <ClerkTokenBridgeInner />
        {children}
      </ClerkProvider>
    </Suspense>
  );
};

export const isClerkAuthEnabled = (): boolean => CLERK_INTEGRATION_ACTIVE;
