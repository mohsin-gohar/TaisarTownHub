# Repair Changelog

**Branch:** repair/complete-audit-20261201  
**Final SHA:** 4b1cf5676d6623400f7fef5e9ef5e354d6195a00  
**Date:** 2026-12-02

> **Reconciliation @ 4b1cf56 (2026-12-02):** PR #42 Open/Draft/not-merged, base `main`, HEAD `4b1cf56`. Independently verified on GitHub: **CI 5/5 PASS** (run 46872216902) + **Docker CI 4/4 PASS** (run 46872216912), incl. Full Stack Integration Test success (job 143430229110). Commits on top of prior 6b4487c: `9b6fcf3` (dockerignore + Clerk lazy-load), `4a6f04c` (audit reconciliation), `4b1cf56` (fix backend/.dockerignore to keep `scripts/healthcheck.php`). Earlier changelog entries preserve historical context. No merge; no production; no Clerk enablement; no Sector 88.

## Commit 1: f5336e5 — feat: complete repository audit, repair, and Clerk authentication (Stage 1)

### Backend
- `backend/config/clerk.php` (NEW) — Clerk configuration
- `backend/database/migrations/2026_12_01_000002_add_clerk_identity_foundation.php` (NEW)
- `backend/database/migrations/2026_12_01_000003_create_clerk_webhook_events_table.php` (NEW)
- `backend/app/Models/ClerkIdentityLink.php` (NEW)
- `backend/app/Support/ClerkJwtVerifier.php` (NEW)
- `backend/app/Support/ClerkIdentityResolver.php` (NEW)
- `backend/app/Support/ClerkWebhookVerifier.php` (NEW)
- `backend/app/Http/Controllers/Api/ClerkWebhookController.php` (NEW)
- `backend/app/Http/Middleware/AuthenticateClerkOrSanctum.php` (NEW)
- `backend/app/Http/Controllers/Api/AuthController.php` (MODIFIED)
- `backend/app/Http/Middleware/EnsureMfaVerified.php` (MODIFIED)
- `backend/app/Support/MfaVerification.php` (MODIFIED)
- `backend/app/Models/User.php` (MODIFIED)
- `backend/app/Providers/AppServiceProvider.php` (MODIFIED)
- `backend/routes/api_definitions.php` (MODIFIED)
- `backend/.env.example` (MODIFIED)
- `backend/composer.json` (MODIFIED)
- `backend/bootstrap/app.php` (MODIFIED)
- `scripts/backup.sh` (MODIFIED)

### Frontend
- `frontend/src/config/clerk.ts` (NEW)
- `frontend/src/auth/ClerkAuth.tsx` (NEW)
- `frontend/src/auth/ClerkSessionBridge.tsx` (NEW)
- `frontend/src/auth/ClerkAuthScreen.tsx` (NEW)
- `frontend/src/App.tsx` (MODIFIED)
- `frontend/src/services/api.ts` (MODIFIED)
- `frontend/e2e/public-pages.spec.ts` (MODIFIED)
- `frontend/package.json` (MODIFIED)

### Infrastructure
- `.github/workflows/docker-ci.yml` (MODIFIED)
- `AUDIT/*` (9 files NEW)

## Commit 2: d926aea — fix: complete outstanding repairs

### Backend
- `backend/bootstrap/app.php` (MODIFIED — middleware priority)
- `backend/app/Http/Middleware/AgencyContext.php` (MODIFIED — request user resolution)
- `backend/app/Support/ClerkJwtVerifier.php` (MODIFIED — azp, audience, nbf, kid recovery)
- `backend/app/Support/ClerkIdentityResolver.php` (MODIFIED — transactional, revoked check)
- `backend/app/Http/Controllers/Api/ClerkWebhookController.php` (MODIFIED — DB error distinction, retry)
- `backend/routes/api_definitions.php` (MODIFIED — Clerk on protected routes)
- `backend/.env.example` (MODIFIED — CLERK_JWT_AUDIENCE)
- `backend/config/clerk.php` (MODIFIED — audience config)

### Frontend
- `frontend/src/App.tsx` (MODIFIED — provider hierarchy, Sector 88 text)
- `frontend/src/auth/ClerkAuth.tsx` (MODIFIED — effect fix)
- `frontend/src/auth/ClerkSessionBridge.tsx` (MODIFIED — ref pattern)

### Audit
- `AUDIT/*` (4 new files, 5 updated)

## Commit 3: bc38e20 — merge: integrate origin/main

### Merged from origin/main
- Stripe invoicing gateway and tests
- Demo content labeling (reverted)
- InfinityFree deployment guide
- SEO sitemap and terms route
- Scaled backend replica CI
- Firefox/WebKit browser smoke tests
- Stripe integration migration

### Conflict Resolution
- `backend/routes/api_definitions.php`: merged Stripe invoice routes, applied Clerk dual-auth, removed redundant auth:sanctum

### Post-merge fixes
- `frontend/public/sitemap.xml` — added privacy-policy URL
- `AUDIT/TEST_EVIDENCE.md` — updated with actual results
- `AUDIT/MASTER_AUDIT_REPORT.md` — updated with final state
- `AUDIT/DEPLOYMENT_READINESS.md` — updated
- `AUDIT/ALL_MISSING_AND_PENDING_TASKS.md` — updated
- `AUDIT/TENANT_ISOLATION_AUDIT.md` — updated
- `AUDIT/CLERK_AUTH_AUDIT.md` — updated
- `AUDIT/REPAIR_CHANGELOG.md` - updated

---

## Commit fffeb87 - chore(audit+deploy): triage secret scan, thread Clerk env, add Hostinger VPS staging package

**Branch:** repair/complete-audit-20261201 (not merged; no deploy; no DNS change)

### Infrastructure
- `docker-compose.yml` (MODIFIED)
  - `APP_URL` now `${APP_URL:-https://api.taisartownhub.com}` on backend/worker/scheduler (staging-aware).
  - Clerk backend env passed to `backend` + `worker` (`CLERK_AUTH_ENABLED`, `CLERK_ALLOW_PRODUCTION`, `CLERK_SECRET_KEY`, `CLERK_PUBLISHABLE_KEY`, `CLERK_JWT_ISSUER`, `CLERK_JWKS_URL`, `CLERK_AUTHORIZED_PARTIES`, `CLERK_JWT_AUDIENCE`, `CLERK_WEBHOOK_SIGNING_SECRET`, `CLERK_JWKS_CACHE_TTL`, `CLERK_CLOCK_SKEW_SECONDS`); defaults preserve Sanctum-only behavior; Clerk disabled unless explicitly enabled.
  - `VITE_CLERK_*` build args passed to `frontend`; `VITE_CLERK_PUBLISHABLE_KEY: ${VITE_CLERK_PUBLISHABLE_KEY:-${CLERK_PUBLISHABLE_KEY:-}}` (either env name works; empty key keeps SPA on Sanctum).
  - No fixed-container/port change; still separate-host staging.
- `frontend/Dockerfile.prod` (MODIFIED): declares `VITE_CLERK_PUBLISHABLE_KEY`, `VITE_CLERK_SIGN_IN_URL`, `VITE_CLERK_SIGN_UP_URL`, `VITE_CLERK_AFTER_SIGN_IN_URL`, `VITE_CLERK_JWT_TEMPLATE` ARG + ENV.
- `.env.example` + `deployment/hostinger-vps/.env.example` + `deployment/hostinger/backend.env.example` (MODIFIED): document staging + Clerk vars; **no secrets**; Clerk default-off.
- `docker compose config`: NOT TESTED locally (no Docker); `npm run lint` PASS.

### Audit tooling + evidence (NEW)
- `scripts/audit/generate-file-ledger.ps1` - regenerate exact `git ls-files` inventory + counts.
- `scripts/audit/inspect-packages-and-secrets.ps1` - isolated ZIP extraction (fresh temp dir outside repo) + case-sensitive redacted secret scan; prints fingerprints only, never values; triage notes.
- `AUDIT_EVIDENCE/isolated-package-and-secret-scan.md` (NEW) - evidence: ZIP SHA-256 + listings + scan results. **0 live findings; 1 informational test-only key.** Supersedes earlier 15-match evidence.
- `AUDIT/FILE_BY_FILE_LEDGER.md` (regenerated): **1209 tracked, 1193 PASS, 16 PENDING APPROVAL, 0 unreviewed** (was 1203 @ c5ce829).

### Hostinger VPS staging package (NEW) `deployment/hostinger-vps/`
- `STAGING.md` - production-mode-parity staging runbook: separate Docker host requirement (fixed container_name + host 80/443 + volumes), DB/Redis/APP_KEY/backup/TLS separation, sizing rationale (not fabricated capacity; validate `docker stats`), placeholder staging hostnames, env checklist, secrets, DNS/TLS, migrations, backup/restore/rollback, preflight+smoke, monitoring (no fabricated alerting; existing timer; external monitoring owner decision), Clerk PENDING APPROVAL, no production/payment/legal invention.
- `staging.env.example` - staging `.env` template; `APP_ENV=production`/`APP_DEBUG=false` parity; separate staging DB; Clerk default-off; no secrets; no production domains.
- `staging-preflight.sh` (NEW, POSIX bash) - staging preflight; production `preflight.sh` hard-requires production domains and cannot be reused; checks parity, `.env` 600, strong distinct secrets, staging hostname (rejects production domains + non-https/localhost), staging CORS, separate DB/Redis + non-production DB name, Clerk default-off, staging TLS, rendered `docker compose config` (fail-closed malware, `RUN_MIGRATIONS=false`, `APP_DEBUG=false`). NOT TESTED here (no Docker; no staging host).
- Reuses existing `INSTALL.md`, `ENVIRONMENT.md`, `preflight.sh`, `deploy.sh`, `backup.sh`, `restore.sh`, `rollback.sh`, `smoke-test.sh`, `tls-bootstrap.sh`, `tls-renew.sh`, `tls-lib.sh`, `generate-app-key.sh`, `systemd/`.

### Explicitly NOT done (unchanged hard rules)
- No merge of PR #42; no production deploy; no DNS change; no infra purchase; no production Clerk enablement (`CLERK_AUTH_ENABLED=false`, `CLERK_ALLOW_PRODUCTION=false`); Sanctum remains primary; no payment model / Sector 88 / legal / Super Admin invention; no secret committed; no `git reset --hard`/`git clean`/force-push/branch deletion.

### Evidence status
- Frontend `npm run lint`: PASS. Backend `ClerkAuthTest|ClerkWebhookTest`: PASS (34/84). Full Feature SQLite: 492 pass / 1 pre-existing DB-specific `AgencyStorageOversightTest` fail (CI MySQL authoritative).
- CI `b26f3d2` PASS; CI `c5ce829` PASS; Docker CI two-replica: prior FAIL + hardened diagnostics; green on `fffeb87` BLOCKED (no local Docker; GitHub rate limit). `fffeb87` CI NOT TESTED.
