import React from 'react';
import { SignIn, SignUp, UserButton } from '@clerk/react';
import { CLERK_INTEGRATION_ACTIVE, CLERK_SIGN_IN_URL, CLERK_SIGN_UP_URL } from '../config/clerk';

/**
 * Clerk authentication screen wrapper.
 *
 * Renders Clerk's pre-built <SignIn /> and <SignUp /> components when Clerk
 * is active. Falls back to rendering nothing (the existing Sanctum AuthPage
 * remains in use when Clerk is inactive).
 */
export const ClerkAuthScreen: React.FC<{ mode: 'sign-in' | 'sign-up' }> = ({ mode }) => {
  if (!CLERK_INTEGRATION_ACTIVE) return null;

  return (
    <div className="clerk-auth-screen">
      {mode === 'sign-in' ? (
        <SignIn
          path={CLERK_SIGN_IN_URL}
          fallbackRedirectUrl={CLERK_SIGN_IN_URL === '/login' ? '/' : CLERK_SIGN_IN_URL}
          routing="path"
        />
      ) : (
        <SignUp
          path={CLERK_SIGN_UP_URL}
          fallbackRedirectUrl={CLERK_SIGN_UP_URL === '/register' ? '/' : CLERK_SIGN_UP_URL}
          routing="path"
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
