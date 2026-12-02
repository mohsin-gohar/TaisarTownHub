# Clerk Authentication Audit

**Date:** 2026-12-02  
**Branch:** repair/complete-audit-20261201  
**Final SHA:** bc38e20d5f380ea177f7d711b2837f4e16ca8260  
**Status:** PARTIAL (implementation complete, tests blocked)

## Current State

Clerk was introduced on `feat/clerk-auth-integration` (b8b63b5) and reverted on main (7ef3ff7).
This audit restored Clerk as an additive layer alongside Sanctum.

## Implementation Status

### Backend

| Component | File | Status |
|-----------|------|--------|
| Config | `backend/config/clerk.php` | Created — production guard, azp, audience |
| JWT Verifier | `backend/app/Support/ClerkJwtVerifier.php` | Created — signature, issuer, azp, nbf, audience, JWKS, unknown kid recovery |
| Identity Resolver | `backend/app/Support/ClerkIdentityResolver.php` | Created — no auto-merge, transactional, concurrent-safe, revoked check |
| Webhook Verifier | `backend/app/Support/ClerkWebhookVerifier.php` | Created — Svix signature, timestamp tolerance |
| Webhook Controller | `backend/app/Http/Controllers/Api/ClerkWebhookController.php` | Created — idempotent on svix_id, failed event retry |
| Dual-Auth Middleware | `backend/app/Http/Middleware/AuthenticateClerkOrSanctum.php` | Created — JWT detection, Sanctum fallback |
| Identity Link Model | `backend/app/Models/ClerkIdentityLink.php` | Created |
| MFA Verification | `backend/app/Support/MfaVerification.php` | Updated — Clerk session stamps (sid-scoped) |
| MFA Middleware | `backend/app/Http/Middleware/EnsureMfaVerified.php` | Updated — Clerk session MFA |
| AuthController | `backend/app/Http/Controllers/Api/AuthController.php` | Updated — mfaVerifyClerkSession |
| User Model | `backend/app/Models/User.php` | Updated — clerk_user_id, clerk_linked_at |
| AppServiceProvider | `backend/app/Providers/AppServiceProvider.php` | Updated — Clerk service bindings |
| Routes | `backend/routes/api_definitions.php` | Updated — webhook + MFA + protected routes |
| Migration | `backend/database/migrations/2026_12_01_000002_*` | Created |
| Migration | `backend/database/migrations/2026_12_01_000003_*` | Created |
| .env.example | `backend/.env.example` | Updated — Clerk env vars |
| composer.json | `backend/composer.json` | Updated — firebase/php-jwt |

### Frontend

| Component | File | Status |
|-----------|------|--------|
| Config | `frontend/src/config/clerk.ts` | Created |
| Provider | `frontend/src/auth/ClerkAuth.tsx` | Created — lazy loading, token bridge |
| Session Bridge | `frontend/src/auth/ClerkSessionBridge.tsx` | Created — session sync, ref pattern |
| Auth Screen | `frontend/src/auth/ClerkAuthScreen.tsx` | Created — sign-in/sign-up/UserButton |
| App Integration | `frontend/src/App.tsx` | Updated — ClerkFeatureProvider wrapper |
| API Service | `frontend/src/services/api.ts` | Updated — token provider support |
| package.json | `frontend/package.json` | Updated — @clerk packages |

## Security Properties

1. **JWT Verification:** Signature, issuer, audience (azp), expiration, nbf, clock-skew, JWKS caching + rotation, unknown kid recovery
2. **No auto-merge:** Clerk identity resolver does NOT merge accounts by email alone
3. **No privilege escalation:** Clerk sign-up does NOT grant any privileged role
4. **Production guard:** CLERK_ALLOW_PRODUCTION=false by default
5. **MFA enforcement:** Clerk sessions require MFA stamp (sid-scoped)
6. **Webhook idempotency:** svix_id uniqueness, retry-safe, failed events retryable, real DB errors not mistaken for duplicates
7. **Tenant context:** AgencyContext runs after auth resolution
8. **Identity linking:** Transactional, concurrent-safe, revoked identities cannot be re-linked

## Default State
- CLERK_AUTH_ENABLED=false — disabled by default
- CLERK_ALLOW_PRODUCTION=false — never enabled without approval
- Sanctum remains primary authentication method

## Remaining Work
- Backend/frontend tests for Clerk (BLOCKED — MySQL not available)
- Production enablement (PENDING APPROVAL)
- Provisioning policy (PENDING APPROVAL)
- Admin identity review API endpoints (not yet implemented)
- Frontend admin interface for identity review (not yet implemented)
