import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (relativePath: string): string =>
  readFileSync(new URL(relativePath, import.meta.url), 'utf8');

test('API layer resolves Clerk tokens first and exposes explicit session states', () => {
  const api = read('../services/api.ts');
  assert.ok(api.includes('async function resolveApiToken'), 'token resolver missing');
  assert.ok(
    api.indexOf("if (apiTokenProvider)") < api.indexOf('return getAuthToken();', api.indexOf('async function resolveApiToken')),
    'runtime provider must be tried before the Sanctum token'
  );
  assert.ok(api.includes("status: 'mfa_required'"), 'MFA-required state missing');
  assert.ok(api.includes("'/auth/mfa/verify-clerk-session'"), 'Clerk MFA endpoint missing');
});

test('AuthPage only renders the Sanctum forms when Clerk is inactive', () => {
  const source = read('../components/public/AuthPage.tsx');
  assert.ok(source.includes("from '../../config/clerk'"), 'Clerk config must be imported');
  assert.ok(source.includes('<ClerkAuthScreen'), 'Clerk screen must be rendered');
  assert.ok(
    /!CLERK_INTEGRATION_ACTIVE[\s\S]{0,120}tab === 'signin'/.test(source),
    'Sanctum sign-in form must be gated on Clerk being inactive'
  );
  assert.ok(
    /!CLERK_INTEGRATION_ACTIVE[\s\S]{0,120}tab === 'register'/.test(source),
    'Sanctum registration form must be gated on Clerk being inactive'
  );
});

test('Clerk session bridge exposes a sign-out handler', () => {
  const bridge = read('./ClerkSessionBridge.tsx');
  assert.ok(bridge.includes('setClerkSignOutHandler'), 'sign-out handler registration missing');
  assert.ok(bridge.includes('useClerk'), 'Clerk signOut must come from the Clerk SDK');
});

test('AppContext distinguishes MFA-required Clerk sessions from expired ones', () => {
  const context = read('../context/AppContext.tsx');
  assert.ok(context.includes('getMeResult'), 'refreshSession must use the explicit session probe');
  assert.ok(context.includes('clerkMfaRequired'), 'MFA gate state missing');
  assert.ok(context.includes('submitClerkMfa'), 'MFA submission missing');
  assert.ok(context.includes('signOutClerkIfActive'), 'logout must end the Clerk session');
});

test('Clerk MFA gate blocks the workspace while a second factor is pending', () => {
  const gate = read('./ClerkMfaGate.tsx');
  assert.ok(gate.includes('clerkMfaRequired'), 'gate must be driven by the MFA state');
  assert.ok(gate.includes('submitClerkMfa'), 'gate must submit the second factor');
  assert.ok(gate.includes('aria-modal="true"'), 'gate must be a modal dialog');
});
