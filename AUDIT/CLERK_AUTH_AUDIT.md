# Clerk Authentication Audit

## Current State

Clerk was introduced on the `feat/clerk-auth-integration` branch (commit b8b63b5) and later reverted on main (commit 7ef3ff7). The revert removed Clerk Stage 3 auth integration but kept Sanctum. This audit restored Clerk as an additive layer alongside Sanctum.

## Implementation Status

### Backend

| Component | File | Status |
|-----------|------|--------|
| Config | `backend/config/clerk.php` | Created |
| JWT Verifier | `backend/app/Support/ClerkJwtVerifier.php` | Created — signature, issuer, azp, clock-skew, JWKS caching |
| Identity Resolver | `backend/app/Support/ClerkIdentityResolver.php` | Created — no auto-merge, admin review for ambiguous |
| Webhook Verifier | `backend/app/Support/ClerkWebhookVerifier.php` | Created — Svix signature verification |
| Webhook Controller | `backend/app/Http/Controllers/Api/ClerkWebhookController.php` | Created — idempotent on svix_id |
| Dual-Auth Middleware | `backend/app/Http/Middleware/AuthenticateClerkOrSanctum.php` | Created |
| Identity Link Model | `backend/app/Models/ClerkIdentityLink.php` | Created |
| MFA Verification | `backend/app/Support/MfaVerification.php` | Updated — Clerk session stamps |
| MFA Middleware | `backend/app/Http/Middleware/EnsureMfaVerified.php` | Updated — Clerk session MFA |
| AuthController | `backend/app/Http/Controllers/Api/AuthController.php` | Updated — mfaVerifyClerkSession |
| User Model | `backend/app/Models/User.php` | Updated — clerk_user_id, clerk_linked_at |
| AppServiceProvider | `backend/app/Providers/AppServiceProvider.php` | Updated — Clerk service bindings |
| Routes | `backend/routes/api_definitions.php` | Updated — webhook + MFA routes |
| Migration | `backend/database/migrations/2026_12_01_000002_*` | Created — users.clerk_user_id |
| Migration | `backend/database/migrations/2026_12_01_000003_*` | Created — clerk_webhook_events |
| .env.example | `backend/.env.example` | Updated — Clerk env vars |
| composer.json | `backend/composer.json` | Updated — firebase/php-jwt |

### Frontend

| Component | File | Status |
|-----------|------|--------|
| Config | `frontend/src/config/clerk.ts` | Created |
| Provider | `frontend/src/auth/ClerkAuth.tsx` | Created |
| Session Bridge | `frontend/src/auth/ClerkSessionBridge.tsx` | Created |
| Auth Screen | `frontend/src/auth/ClerkAuthScreen.tsx` | Created |
| App Integration | `frontend/src/App.tsx` | Updated — ClerkFeatureProvider wrapper |
| API Service | `frontend/src/services/api.ts` | Updated — token provider support |
| package.json | `frontend/package.json` | Updated — @clerk/clerk-js, @clerk/react |

## Security Properties

1. **JWT Verification:** Signature, issuer, audience (azp), expiration, issued-at, clock-skew, JWKS caching + rotation
2. **No auto-merge:** Clerk identity resolver does NOT merge accounts by email alone
3. **No privilege escalation:** Clerk sign-up does NOT grant any privileged role
4. **Production guard:** `CLERK_ALLOW_PRODUCTION=false` by default
5. **MFA enforcement:** Clerk sessions require MFA stamp (sid-scoped)
6. **Webhook idempotency:** svix_id uniqueness, retry-safe, failed events retryable
7. **Tenant context:** AgencyContext runs after auth resolution

## Default State
- `CLERK_AUTH_ENABLED=false` — disabled by default
- `CLERK_ALLOW_PRODUCTION=false` — never enabled without explicit approval
- Sanctum remains primary authentication method

## Remaining Work
- Clerk tests (backend + frontend) need to be written
- Clerk npm packages need to be installed
- Production enablement requires business decision
