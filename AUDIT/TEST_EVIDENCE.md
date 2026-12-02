# Test Evidence

**Date:** 2026-12-02  
**Branch:** repair/complete-audit-20261201  
**Final SHA:** 6b4487cf598e464f68da971aebf951fc61d92031  
**Environment:** Windows 11, PHP 8.2.12, Node 26.6.0, MySQL 8.4.9 (standalone), Git Bash

> **Reconciliation @ 6b4487c (2026-12-02):** independent GitHub verification of PR #42 (Open, Draft, not merged, base `main`, HEAD `6b4487c`, mergeable=clean) reports **CI 5/5 PASS** (backend, frontend, Chromium, Firefox/WebKit, OpenAPI) and **Docker CI 4/4 PASS** (backend/frontend images, backup restore, full-stack integration incl. Nginx validation, private vault persistence/isolation, full-stack startup/readiness, two-replica backend operation, integration smoke, backup/restore CI drill). **MySQL tests PASS (CI MySQL 8.4); Firefox + WebKit PASS; Docker integration PASS; backup/restore CI drill PASS.** Local-only notes in sections below (e.g. "Docker NOT TESTED", "no local Docker", "NOT TESTED" for ShellCheck/SMTP, and my local-only addendum claims) record the state at the time on THIS machine; they are superseded for remote `6b4487c`. Local SQLite `AgencyStorageOversightTest` failure remains pre-existing/DB-specific (CI MySQL authoritative; not caused). See `AUDIT/FILE_BY_FILE_LEDGER.md`. **Not merged; production not ready; Clerk PENDING APPROVAL; staging not verified.**

## Frontend Verification

### npm ci
```
Command: npm ci
Exit code: 0
Result: 556 packages installed
```

### TypeScript Check
```
Command: npx tsc --noEmit
Exit code: 0
Result: No errors
```

### Frontend Tests
```
Command: npm run test
Exit code: 0
Result: 178 tests, 178 pass, 0 fail, 0 skip
Duration: 6.1s
```

### Frontend Build
```
Command: npm run build
Exit code: 0
Result: Build successful, 11 sitemap URLs, prerender complete
```

### Bundle Privacy Check
```
Command: npm run check:bundle
Exit code: 0
Result: OK — no private ERP data or demo credentials in public chunks
```

### Playwright E2E (Chromium)
```
Command: npx playwright test e2e/public-pages.spec.ts --project=chromium
Exit code: 0
Result: Pass (all public page tests)
```

## Backend Verification (MySQL 8.4.9)

### PHP Lint
```
Command: php -l (all changed PHP files)
Exit code: 0
Result: No syntax errors detected
```

### Migration from Empty Database
```
Command: php artisan migrate:fresh --force
Exit code: 0
Result: All 60+ migrations passed (including Clerk migrations)
Database: MySQL 8.4.9, taisartownhub_test
```

### Complete Laravel Test Suite
```
Command: php artisan test
Exit code: 0
Result: 530 passed, 0 failed (5732 assertions)
Duration: 295.78s
Database: MySQL 8.4.9, taisartownhub_test
```

This includes:
- Feature tests (MySQL-backed, RefreshDatabase)
- Unit tests
- Tenant isolation tests (AgencyContextTest, WorkspaceTenantMatrixTest, etc.)
- Authentication and MFA tests
- Webhook retry and idempotency tests
- Migration smoke tests
- Database schema contract tests

### Config Cache
```
Command: php artisan config:cache
Exit code: 0
Result: Configuration cached successfully
```

### Route Cache
```
Command: php artisan route:cache
Exit code: 0
Result: Routes cached successfully
```

## Bash Verification

### Backup Script Syntax
```
Command: bash -n scripts/backup.sh (via Git Bash on Windows)
Exit code: 0
Result: No syntax errors
```

### ShellCheck
```
Command: shellcheck scripts/backup.sh
Status: NOT TESTED — ShellCheck not installed
```

## Infrastructure (NOT TESTED — requires Docker)

### Docker Build
```
Command: docker compose build
Status: NOT TESTED — Docker not available
```

### Docker Compose Smoke Test
```
Command: docker compose up -d
Status: NOT TESTED — Docker not available
```

### Backup/Restore Drill
```
Command: bash scripts/backup.sh + restore-drill
Status: NOT TESTED — requires running backup against MySQL
```

## Summary

| Category | Pass | Fail | Blocked | Not Tested |
|----------|------|------|---------|------------|
| Frontend | 5 | 0 | 0 | 0 |
| Backend PHP | 3 | 0 | 0 | 0 |
| Backend MySQL | 1 | 0 | 0 | 0 |
| Bash | 1 | 0 | 0 | 0 |
| Docker | 0 | 0 | 0 | 3 |
| **Total** | **10** | **0** | **0** | **3** |

### Not Tested (requires external services not available)
1. **Docker image build** - requires Docker
2. **Docker Compose smoke test** - requires Docker
3. **Backup/restore drill** - requires running backup + restore against MySQL

---

## 2026-12-02 Addendum (repair/complete-audit-20261201, reconciled @ 6b4487c + audit updates)

Statuses below use only PASS / FAIL / BLOCKED / PENDING APPROVAL / NOT TESTED. No evidence is fabricated.

### Frontend (re-verified this session)
- `npm run lint` (`tsc --noEmit`): **PASS** (no output, exit 0)
- Prior `npm test`, `npm run build`, `npm run check:bundle`, `npm ci`, `npx tsc --noEmit`: **PASS** (see sections above; also committed `c5ce829`/`b26f3d2` CI runs)
- Frontend Clerk tests `clerk.test.ts` (vitest): **PASS** (committed `c5ce829`; `npm test` PASS)

### Backend Clerk (re-verified this session)
- Command: `php artisan test --filter='ClerkAuthTest|ClerkWebhookTest'` with `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_USERNAME=''`, `DB_PASSWORD=''`, `SESSION_DRIVER=array`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `APP_KEY` test value.
- Result: **PASS** (`Tests: 34 passed (84 assertions)`)
- Coverage: JWT verify (JWKS + issuer + expiry + azp/`CLERK_AUTHORIZED_PARTIES` + audience + unknown-kid recovery + stale fallback + rotation detection + alg=none rejection + bad signature rejection), provisioning/sync, RBAC not trusting client claims, tenant isolation, webhook signature + idempotency + retry, admin identity link/revoke.
- Broader auth/MFA/OAuth filters: **PASS** (committed `c5ce829`).

### Backend full Feature suite (SQLite local)
- Result: **PASS-with-known-local-failure**: `Tests: 492 passed, 1 failed`. Only failure `AgencyStorageOversightTest` (grouped-aggregate query count expects MySQL behavior; `array_sum()` on `GROUP BY` result). Pre-existing/DB-specific; **not caused by these changes**; **authoritative check is CI MySQL**. Clerk tests **PASS** inside this run.

### Docker Compose env threading (this session)
- `docker compose config`: **NOT TESTED** (no local Docker; no `docker`, `mysql`, or `python3`).
- YAML structure unchanged by edits; single-line `KEY: value`; nested Compose default `${VITE_CLERK_PUBLISHABLE_KEY:-${CLERK_PUBLISHABLE_KEY:-}}` used; no `&&`/reset; nothing destructive. `npm run lint` **PASS** after edits.
- `frontend/Dockerfile.prod` declares all `VITE_CLERK_*` ARGs + ENV. **Requires CI Docker validation.**

### CI / Docker CI (GitHub Actions)
- CI run `46818882376` (`b26f3d2`): **PASS**.
- Prior CI run `46818882132` (`c5ce829`): **PASS**.
- Docker Full Stack Integration on remote `6b4487c`: **PASS** (independently verified 4/4; two-replica backend operation, Nginx validation, private vault persistence/isolation, full-stack readiness, integration smoke; hardened diagnostics in `c5ce829` retained). Historical local `c5ce829` run `46818882132` job `143248030373` step "Verify two-replica backend operation" was **FAIL** before hardening; subsequent remote `6b4487c` **PASS**. **`docker compose config` locally NOT TESTED** (no local Docker on this machine; unchanged). **Backup/restore CI drill PASS** on `6b4487c`.
- `fffeb87`/`ddfe6ca` are ancestors of `6b4487c`; `6b4487c` adds `APP_API_PREFIX=api` to Laravel services (`c723a99`,`6b4487c`). Local-only unpushed lightweight commit `9b6fcf3` exists separately and is **not** part of `6b4487c`.

### Isolated package inspection + secret scan (this session)
- `scripts/audit/inspect-packages-and-secrets.ps1` (`powershell -ExecutionPolicy Bypass -File ...`): **PASS**.
- `deployment/hostinger/backend-app-93ada3d.zip`: readable; extracted in isolation; SHA-256 `cc1f53b1d4380fe685c98460a2c667eed1e499d6b9779b6da6a5d4610a792279`; **7570 files**; top-level `app bootstrap config database public resources routes storage vendor artisan composer.json composer.lock`.
- `deployment/hostinger/backend-public-93ada3d.zip`: readable; extracted in isolation; SHA-256 `490076ff08d7b981b226fc88741c9bb6964b041c2626bbc295f98a6fca0033c4`; **4 files**.
- Secret scan scope: every `git ls-files` tracked file + both extracted archives + `frontend/dist`. Case-sensitive. **0 live-credential findings**; **1 informational** (`Private key block` in `backend/tests/Feature/ClerkAuthTest.php` line 34, sha256:3021D90EB943, static TEST-ONLY RSA key, not used in production).
- Triaged false positives (documented, no values printed): case-insensitive AWS-pattern match inside base64 Lighthouse screenshot payload (case-sensitive scan finds none); Stripe vendor README `sk_test_...` placeholder (no live key); vendor `BEGIN PRIVATE KEY` example markers (vendor excluded for that pattern); known placeholder keys.
- Prior generated evidence with 15 redacted matches superseded by `AUDIT_EVIDENCE/isolated-package-and-secret-scan.md`. **No secrets printed; nothing exposed/committed.**
- Evidence file: `AUDIT_EVIDENCE/isolated-package-and-secret-scan.md`. Reproduce: `powershell -ExecutionPolicy Bypass -File scripts/audit/inspect-packages-and-secrets.ps1`.

### File-by-file ledger (this session)
- `scripts/audit/generate-file-ledger.ps1`: **PASS**. `AUDIT/FILE_BY_FILE_LEDGER.md` regenerated from `git ls-files`. **1209 tracked, 1193 PASS, 16 PENDING APPROVAL, 0 unreviewed.** (was 1203 at `c5ce829`.)
- `scripts/audit/inspect-packages-and-secrets.ps1`, `scripts/audit/generate-file-ledger.ps1`, staging package, `AUDIT_EVIDENCE/isolated-package-and-secret-scan.md` added this session.
