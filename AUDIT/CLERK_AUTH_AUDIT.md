# Clerk Auth Audit

**Date:** 2026-12-01  
**Status:** **PARTIALLY IMPLEMENTED / NOT PRODUCTION VERIFIED**

## Evidence inspected
- `backend/config/clerk.php` - Clerk disabled by default, production guard, issuer/JWKS/AZP/webhook config.
- `backend/app/Support/ClerkJwtVerifier.php` - verifies signature via JWKS, issuer, azp, clock skew, caches JWKS.
- `backend/app/Support/ClerkIdentityResolver.php`, `ClerkWebhookVerifier.php`, `ClerkWebhookController.php` - present.
- `backend/app/Http/Middleware/AuthenticateClerkOrSanctum.php` - dual auth middleware; sets auth_provider/clerk_claims.
- `backend/app/Http/Middleware/EnsureMfaVerified.php` - supports Clerk session MFA stamps.
- `backend/routes/api_definitions.php` - Clerk webhook public route; `mfa/verify-clerk-session` uses AuthenticateClerkOrSanctum. Most authenticated routes use `auth:sanctum` only.
- Frontend: `frontend/src/config/clerk.ts`, `frontend/src/auth/*`, `frontend/src/services/api.ts` has `setApiTokenProvider`.

## Gaps / Risks
- **P1:** Normal authenticated API routes are not Clerk-capable (auth:sanctum only). Clerk JWTs will not be accepted for most API endpoints.
- **P1:** End-to-end Clerk login/register/linking/session refresh/logout/webhook retry not browser/E2E verified in this pass.
- **P2:** Need owner-provided Clerk dashboard config, keys, JWKS issuer, authorized parties, webhook secret.
- **P2:** Identity linking/provisioning behavior needs full integration tests with real Clerk-shaped payloads and tenant/RBAC assertions.

## Required before production
- Decide and implement route auth strategy (dual middleware or token exchange) consistently.
- Add integration tests for valid/invalid/expired/wrong-issuer/wrong-azp tokens, linking, unlinked identity, blocked/suspended user, webhook idempotency/retry/failure.
- Browser E2E for Clerk login/logout/session restore and Sanctum fallback.
