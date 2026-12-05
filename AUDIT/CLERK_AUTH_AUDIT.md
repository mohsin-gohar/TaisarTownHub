# Clerk Authentication Audit

**Date:** 2026-12-04
**Branch:** repair/complete-audit-20261201
**Status:** IMPLEMENTED + LOCAL TESTED; PRODUCTION `PENDING OWNER APPROVAL` / `BLOCKED`. No production enablement.
**Stopping point reconciled:** prior report said no admin identity review / no frontend; current source has `ClerkIdentityController`, routes, tests, and `AdminClerkIdentities`. Stale report replaced.

## Current State
- Clerk is **additive** alongside **Sanctum**; no Laravel/Sanctum replacement; Super Admin, MFA, RBAC, agency memberships, tenant isolation preserved.
- `CLERK_AUTH_ENABLED=false`; `CLERK_ALLOW_PRODUCTION=false`. Production `production` + no `CLERK_ALLOW_PRODUCTION` blocks. Frontend `CLERK_INTEGRATION_ACTIVE` only if `VITE_CLERK_PUBLISHABLE_KEY`.
- No real Clerk provider provisioned; no secrets; no production `.env`; no `APP_KEY`. No deploy.

## Backend
- `backend/config/clerk.php`, `ClerkJwtVerifier`, `ClerkIdentityResolver`, `ClerkWebhookVerifier`, `ClerkWebhookController`, `ClerkIdentityController`, `AuthenticateClerkOrSanctum`, `ClerkIdentityLink`, `MfaVerification`, `EnsureMfaVerified`, `AuthController::mfaVerifyClerkSession`.
- `AppServiceProvider` binds singletons; `AgencyContext` after auth; `EnsureMfaVerified`.
- `POST /api/clerk/webhook` public + `ClerkWebhookVerifier`, `ClerkWebhookEvent`, svix idempotency + out-of-order + retry. `webhook.hides` when disabled.
- `POST /api/auth/mfa/verify-clerk-session` (MFA endpoint allowlisted) `mfaVerifyClerkSession`; `sid`-scoped `MfaVerification::isClerkSessionVerified`; no Sanctum token issued; `POST .../verify-clerk-session` rejects Sanctum.
- **Admin identity review:** `GET /api/admin/clerk-identities`, `GET /api/admin/clerk-identities/candidates`, `POST /api/admin/clerk-identities/link`, `POST /api/admin/clerk-identities/revoke`; `admin.manage_users`; no auto-merge; no privilege escalation; local user preserved; concurrent `lockForUpdate`; `ClerkIdentityLink` status; audit `clerk_identity.link/revoke`.
- `POST link` local `user_id`, `clerk_user_id`; no role changes. `revoke` clears `users.clerk_user_id` + `clerk_linked_at`, marks `revoked`, clears stale `linked`, local account + Sanctum preserved; re-link explicit. **`ClerkIdentityResolver::revoke` no longer leaves stale linked.**
- `ClerkIdentityResolver::link` restore revoked only admin; no email-only auto. `ClerkWebhookController user.deleted` revokes only Clerk mapping. `user.updated` syncs verified primary email only; doesn't rewrite blocked. `user.created` pending review.
- **JWT verification:** `firebase/php-jwt`, JWKS fetch + cache + stale-on-error + unknown-kid retry, issuer, `exp`, `nbf`, leeway, `sub`, `aud`, `azp`, production non-empty `CLERK_AUTHORIZED_PARTIES`, `CLERK_JWT_ISSUER`, `CLERK_JWKS_URL`, `CLERK_SECRET_KEY` server-only, no token logging. `looksLikeJwt` + `clerkEnabled`. `authenticationBlockedReason`. Sanctum fallback `Auth::guard('sanctum')`.
- **MFA preserved.** `MfaVerification`, Sanctum token-bound stamps, Clerk `sid`, global admin policy, no disabling `EnsureMfaVerified`.
- **RBAC/tenant preserved.** `requirePermission`, `requireAny`, `isSuperAdmin`, `isPlatformUser`, `AgencyContext`, memberships; no `X-Agency-Id` trust; no `Clerk` role auto-grant. Agency memberships unaffected by link/revoke.
- Migrations `2026_12_01_000002_add_clerk_identity_foundation`, `2026_12_01_000003_create_clerk_webhook_events_table`. No new migration; not run production. The Clerk feature tests did not require `migrate:fresh`; a separate, newly created empty E2E-only database was fresh-migrated for browser tests. MariaDB tables `users.clerk_user_id`, `clerk_linked_at`, `clerk_identity_links`, `clerk_webhook_events`. No existing database reset.

## Frontend
- `ClerkFeatureProvider`, lazy `ClerkSessionBridge`, `ClerkMfaGate`, `ClerkAuthScreen`, `@clerk/*`.
- `setApiTokenProvider`, Clerk first then Sanctum, `getMeResult`, `mfa_required`, `clerkMfaRequired`, `submitClerkMfa`, `refreshSession`, `signOutClerkIfActive`, no token output. `ClerkSessionBridge` ref no loops.
- `AuthPage` Clerk only when active; Sanctum when inactive; MFA not bypassed. `AUTH_FLOW_PATHS`. Privacy updated.
- **Admin `clerk_identities` tab `AdminClerkIdentities`**: review queue filters, `admin.manage_users`, no auto-merge, `Link` candidate search, `Revoke`, no fake success, refresh, error. `api` `getAdminClerkIdentities`, `getAdminClerkIdentityCandidates`, `linkAdminClerkIdentity`, `revokeAdminClerkIdentity`. No secrets.
- `CLERK_*` + `VITE_CLERK_*` placeholders; defaults. no production provider.

## Tests (local, actual)
- `php artisan test --filter Clerk`: **24 passed / 90 assertions** on isolated DB port 3307. Covers valid token, disabled, expired, missing exp, issuer, azp, unlinked, blocked, kid recovery, stale JWKS, audience, revoke+admin link, MFA endpoint, admin review, operator denied, webhook valid/idempotent/signature/stale/disabled/delete/update/blocked/out-of-order.
- Frontend `npm run verify`: **PASS** (incl. `clerk.test.ts`, tsc, build, bundle).
- No live Clerk JWKS, no real webhook, no production. The Clerk-specific suite ran against the isolated migrated test DB; separate Playwright setup used `migrate:fresh` only against a new empty E2E DB. No previous `MySQL unavailable` claim.

## Remaining `PENDING OWNER DECISION` / `BLOCKED`
- Production enablement `CLERK_AUTH_ENABLED=true`, `CLERK_ALLOW_PRODUCTION=true`, `VITE_CLERK_PUBLISHABLE_KEY`, `CLERK_*`, `VITE_CLERK_*` provisioned securely; `CLERK_AUTHORIZED_PARTIES`, issuer/JWKS, `CLERK_JWT_AUDIENCE`, `CLERK_SECRET_KEY`, `CLERK_WEBHOOK_SIGNING_SECRET`, `CLERK_WEBHOOK_SIGNING_SECRET`; no `APP_KEY`. Not changed.
- **Provisioning policy** no auto-create/no email auto-merge; admin `admin.manage_users`; `ClerkWebhook` pending review. `ClerkIdentityController` link `email_verified_at` policy **not fully specified**; no auto link. Owner approval.
- **Super Admin / MFA mapping** verify in target Clerk + local roles; no production evidence.
- **Tenant isolation on real agencies** local tests only.
- Production webhook URL registration, JWKS/network, Google? no. `CLERK_ALLOW_PRODUCTION` explicit. no production deploy.
- `frontend admin interface` implemented but **not production tested**. No `admin.manage_users` grant changed.
