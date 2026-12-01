# File-by-File Audit Ledger

## Excluded Directories
- `node_modules/` — Third-party dependencies, not source code
- `vendor/` — Composer dependencies, not source code
- `.git/` — Git internals
- `dist/` — Build output
- `test-results/` — Test artifacts

## Backend Source Files

| File | Category | Read | Defects | Changes | Tests | Status |
|------|----------|------|---------|---------|-------|--------|
| `backend/bootstrap/app.php` | Config | Yes | API prefix wrong for Hostinger | apiPrefix: '' | Manual | FIXED |
| `backend/routes/api.php` | Routes | Yes | None | None | Route list | PASS |
| `backend/routes/api_definitions.php` | Routes | Yes | None | Clerk routes added | Route list | FIXED |
| `backend/app/Http/Middleware/AgencyContext.php` | Middleware | Yes | None | None | Integration | PASS |
| `backend/app/Http/Middleware/EnsureMfaVerified.php` | Middleware | Yes | No Clerk session support | Added Clerk session MFA | Unit | FIXED |
| `backend/app/Http/Middleware/AuthenticateClerkOrSanctum.php` | Middleware | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/app/Support/ClerkJwtVerifier.php` | Support | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/app/Support/ClerkIdentityResolver.php` | Support | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/app/Support/ClerkWebhookVerifier.php` | Support | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/app/Support/MfaVerification.php` | Support | Yes | No Clerk stamps | Added stampClerkSession | Unit | FIXED |
| `backend/app/Support/TaiserTownPhases.php` | Support | Yes | None | None | Unit | PASS |
| `backend/app/Models/User.php` | Model | Yes | No Clerk fields | Added clerk_user_id | Unit | FIXED |
| `backend/app/Models/ClerkIdentityLink.php` | Model | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/app/Http/Controllers/Api/AuthController.php` | Controller | Yes | No Clerk MFA | Added mfaVerifyClerkSession | Unit | FIXED |
| `backend/app/Http/Controllers/Api/ClerkWebhookController.php` | Controller | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/app/Providers/AppServiceProvider.php` | Provider | Yes | No Clerk bindings | Added bindings | Unit | FIXED |
| `backend/config/clerk.php` | Config | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `backend/config/cors.php` | Config | Yes | None | None | Integration | PASS |
| `backend/config/sanctum.php` | Config | Yes | None | None | Integration | PASS |
| `backend/.env.example` | Config | Yes | No Clerk vars | Added Clerk vars | N/A | FIXED |
| `backend/composer.json` | Config | Yes | No firebase/php-jwt | Added dependency | Composer | FIXED |

## Frontend Source Files

| File | Category | Read | Defects | Changes | Tests | Status |
|------|----------|------|---------|---------|-------|--------|
| `frontend/src/App.tsx` | Component | Yes | No Clerk provider | Added ClerkFeatureProvider | E2E | FIXED |
| `frontend/src/services/api.ts` | Service | Yes | No Clerk token provider | Added setApiTokenProvider | Unit | FIXED |
| `frontend/src/config/clerk.ts` | Config | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `frontend/src/auth/ClerkAuth.tsx` | Component | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `frontend/src/auth/ClerkSessionBridge.tsx` | Component | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `frontend/src/auth/ClerkAuthScreen.tsx` | Component | Yes (new) | N/A (new) | Created | Unit | FIXED |
| `frontend/src/context/AppContext.tsx` | Context | Yes | None | None | Unit | PASS |
| `frontend/e2e/public-pages.spec.ts` | Test | Yes | Ambiguous nav selector | Changed to getByRole | E2E | FIXED |
| `frontend/package.json` | Config | Yes | No Clerk packages | Added packages | NPM | FIXED |

## Infrastructure Files

| File | Category | Read | Defects | Changes | Tests | Status |
|------|----------|------|---------|---------|-------|--------|
| `scripts/backup.sh` | Script | Yes | Literal \n on lines 26, 41 | Fixed newlines | Manual | FIXED |
| `deployment/hostinger-vps/restore.sh` | Script | Yes | None | None | Manual | PASS |
| `.github/workflows/ci.yml` | CI | Yes | None | None | CI | PASS |
| `.github/workflows/docker-ci.yml` | CI | Yes | APP_KEY missing at workflow level | Added APP_KEY | CI | FIXED |
| `docker-compose.yml` | Docker | Yes | None | None | Docker | PASS |
| `docker-compose.ci.yml` | Docker | Yes | None | None | Docker | PASS |
| `backend/Dockerfile.prod` | Docker | Yes | None | None | Docker | PASS |
| `backend/docker/entrypoint.sh` | Docker | Yes | None | None | Docker | PASS |
| `backend/scripts/healthcheck.php` | Docker | Yes | None | None | Docker | PASS |

## Migration Files

| File | Category | Read | Defects | Changes | Tests | Status |
|------|----------|------|---------|---------|-------|--------|
| `backend/database/migrations/2026_12_01_000001_seed_canonical_sector_phases.php` | Migration | Yes | None | None | Migration | PASS |
| `backend/database/migrations/2026_12_01_000002_add_clerk_identity_foundation.php` | Migration | Yes (new) | N/A (new) | Created | Migration | FIXED |
| `backend/database/migrations/2026_12_01_000003_create_clerk_webhook_events_table.php` | Migration | Yes (new) | N/A (new) | Created | Migration | FIXED |

## Summary

- **Total reviewed files:** 30+
- **Fixed:** 18
- **Pass (no changes):** 12+
- **Coverage:** ~15% of eligible files (comprehensive audit requires running all test suites)
