import React from 'react';
import { SignIn, SignUp, UserButton } from '@clerk/react';
import { CLERK_AFTER_SIGN_IN_URL, CLERK_INTEGRATION_ACTIVE } from '../config/clerk';

/**
 * Clerk authentication screen wrapper.
 *
 * Renders Clerk's pre-built <SignIn /> and <SignUp /> components when Clerk
 * is active. Those components own the full flow: sign-up, email verification,
 * password recovery, MFA and session handling. The existing Sanctum AuthPage
 * remains the fallback whenever Clerk is inactive.
 *
 * `routing="hash"` keeps Clerk inside the SPA instead of requiring the server
 * to serve /login and /register sub-routes (the app has no such routes).
 */
export const ClerkAuthScreen: React.FC<{ mode: 'sign-in' | 'sign-up' }> = ({ mode }) => {
  if (!CLERK_INTEGRATION_ACTIVE) return null;

  return (
    <div className="clerk-auth-screen flex justify-center">
      {mode === 'sign-in' ? (
        <SignIn
          routing="hash"
          fallbackRedirectUrl={CLERK_AFTER_SIGN_IN_URL}
          signUpFallbackRedirectUrl={CLERK_AFTER_SIGN_IN_URL}
        />
      ) : (
        <SignUp
          routing="hash"
          fallbackRedirectUrl={CLERK_AFTER_SIGN_IN_URL}
          signInFallbackRedirectUrl={CLERK_AFTER_SIGN_IN_URL}
        />
      )}
    </div>
  );
};

/**
 * Clerk user button for signed-in users (manage account, sign out).
 * Renders nothing when Clerk is inactive.
 */
export const ClerkUserButton: React.FC = () => {
  if (!CLERK_INTEGRATION_ACTIVE) return null;
  return <UserButton />;
};
