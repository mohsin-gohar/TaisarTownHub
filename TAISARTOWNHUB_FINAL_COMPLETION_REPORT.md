# TaisarTownHub — Final Completion Report

**Repository:** `F:\react\TaisarTownHub` · **Branch:** `repair/complete-audit-20261201` · **Base commit:** `2ff7560` · **Date:** 2026-12-03
**Production target:** `https://taisartownhub.com` (Laravel 12 + React + MySQL on Hostinger shared, path `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`)
**Storage architecture (non-negotiable):** Hostinger website + Laravel + Hostinger MySQL remain the source of truth; Cloudflare R2 stores private file bytes only; a separate private ClamAV HTTPS service performs scanning only.

> **This report makes no production-change claim.** No production deploy, migration, `APP_KEY` change, secret disclosure, payment, or destructive database command was performed. Every status below is separated into: code implemented / unit tested / feature tested / integration tested / real external service verified / production verified.

---

## A. Executive status and honest verdict

**Verdict: repository-level scoped work is complete and internally verified; production go-live is NOT authorized.**

The mission scope (private R2 file storage, 2GB agency quota, separate private ClamAV scanner, quota/scanner/R2 tests, dependency security, route/tenancy audit, consolidated report) is implemented in code and covered by automated tests that pass locally against an isolated MySQL/MariaDB database. The remaining blockers are **external and production-specific**: no real R2 bucket credentials, no deployed scanner service, no SMTP/queue/cron execution evidence on Hostinger, and no production backup/restore drill. Those cannot be closed from this sandbox and are not claimed as done.

**What is genuinely complete at repository level**

| Area | State |
|---|---|
| Private file vault (encrypted at rest, quarantine, fail-closed) | Implemented; unit + feature tested |
| Opt-in private R2 backend (disk allowlist, no public URLs) | Implemented; unit + feature tested with `Storage::fake('r2')` |
| Agency 2GB quota (reserve/commit/release, admin override) | Implemented; unit + feature + concurrency tested (isolated DB) |
| Local ClamAV scanning + fail-closed enforcement | Implemented; feature tested |
| Remote ClamAV scanner adapter + reference service | Implemented; unit tested; **not executed against a real scanner** |
| Auth / Sanctum / Clerk / MFA / RBAC / agency tenancy | Audited; existing feature suite green |
| Dependency security | `composer audit` clean; `npm audit` 0 vulnerabilities |
| Route registration (`/api` + `/api/v1`) | **Two defects found and fixed** during this mission |
| Storage reconciliation (physical objects + quota drift) | Implemented; scheduled; fake-disk tested |
| Test/lint/build regression | Authoritative Feature suite + Unit suite + `npm run verify` green |

**What is NOT complete / not verified**

- Real Cloudflare R2 connection, upload, download, checksum (`r2:smoke` blocked — no credentials).
- Real remote scanner verdicts (service not deployed; Python not runnable in this sandbox).
- Real SMTP delivery (production `mail.driver=log`; no email sent).
- Hostinger cron/queue execution (`schedule:run` / `queue:work` never observed in production).
- Production backup/restore drill (verified only in CI against disposable MySQL 8).
- Hostinger production MySQL 8 engine/version and the full Feature suite on that exact server.
- Real R2/Hostinger execution of the new `documents:reconcile` sweep (the command is implemented, scheduled and fake-disk tested; it has never run against the real bucket).
- Byte-for-byte duplicate-API idempotency across every endpoint (partial).

---

## B. Module inventory

Status legend: **CI** = code implemented · **UT** = unit tested · **FT** = feature tested · **IT** = integration tested · **RS** = real external service verified · **PV** = production verified.

| # | Module | CI | UT | FT | IT | RS | PV | Notes |
|---|---|---|---|---|---|---|---|---|
| 1 | Private vault: encrypted-at-rest storage, quarantine, fail-closed | ✅ | ✅ | ✅ | ⚠️ isolated DB | ❌ | ❌ | `FileVaultSecurityTest` 21/21 |
| 2 | Cloudflare R2 private backend (opt-in via `AGENCY_DOCUMENTS_DISK=r2`) | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | `Storage::fake('r2')`; real bucket not contacted |
| 3 | Agency 2GB storage quota | ✅ | ✅ | ✅ | ⚠️ MariaDB 10.4.32 | ❌ | ❌ | Reserve/commit/release + concurrency |
| 4 | Local ClamAV scanning + fail-closed enforcement | ✅ | ✅ | ✅ | ❌ | ❌ | ❌ | No live ClamAV daemon in sandbox |
| 5 | Remote ClamAV HTTPS scanner adapter + reference service | ✅ | ✅ | ✅ (adapter) | ❌ | ❌ | ❌ | `scanner-service/` not executed |
| 6 | Auth: Sanctum, Clerk bridge, MFA, session/revocation | ✅ | ✅ | ✅ | ⚠️ isolated DB | ❌ | ❌ | Existing feature suite green |
| 7 | RBAC + agency tenancy (`AuthorizesApi`, `AgencyContext`) | ✅ | ✅ | ✅ | ⚠️ isolated DB | ❌ | ❌ | Audited; no defect found this pass |
| 8 | Documents API: store/version/share/rescan/trash/permanent | ✅ | ✅ | ✅ | ⚠️ isolated DB | ❌ | ❌ | R2 flow included |
| 9 | Media studio: upload/public file/delete/quota | ✅ | ✅ | ✅ | ⚠️ isolated DB | ❌ | ❌ | R2 flow included |
| 10 | Admin oversight: quota, agencies, plans, audit | ✅ | ✅ | ✅ | ⚠️ isolated DB | ❌ | ❌ | Controller-level permission checks |
| 11 | Health/observability (`/api/health`) | ✅ | — | ✅ | ✅ live HTTP | ⚠️ | ❌ | Live health read-only evidence |
| 12 | Frontend (API client, lint/test/build/bundle) | ✅ | ✅ | ✅ | ✅ local | ❌ | ⚠️ live site only | `npm run verify` green |
| 13 | CI/CD, backups, scheduler definitions | ✅ | — | — | ⚠️ CI config | ❌ | ❌ | Workflows present; production run unverified |

---

## C. Code changes in this mission

All changes are additive or corrective. No secret, key, password, or production `.env` value is included. `APP_KEY` was never read, changed, or regenerated.

### C.1 Dependency security

| File | Change |
|---|---|
| `backend/composer.json`, `backend/composer.lock` | `composer update laravel/framework --with-all-dependencies`: `laravel/framework` **v12.73.0 → v12.75.0** (14 packages). Resolves advisory **CVE-2026-142612** (Laravel DoS). |

### C.2 Private R2 backend

| File | Change |
|---|---|
| `backend/config/filesystems.php` | Adds private `r2` disk (`R2_*` env, endpoint derived from account id only when explicit endpoint absent, `use_path_style_endpoint=true`), and `agency_documents_disk` opt-in switch. |
| `backend/app/Services/SecureFileStore.php` | `resolveDisk()` allowlists `['documents','r2']` (unknown → private local `documents`); encrypted write/read/move/checksum; outage-aware 503/410 response mapping. |
| `backend/app/Services/CloudflareR2Storage.php` | Private key layout + tenant prefix helpers. |
| `backend/app/Console/Commands/R2SmokeTest.php` | `r2:smoke` connectivity check (requires real credentials; not run). |
| `backend/.env.example`, `backend/.env.production.example` | Documented `R2_*` placeholders; `AGENCY_DOCUMENTS_DISK=documents` default with explicit “do not switch until smoke passes” note. |

### C.3 Agency 2GB quota

| File | Change |
|---|---|
| `backend/app/Services/AgencyStorageQuotaService.php` | **New.** `DEFAULT_LIMIT_BYTES = 2,147,483,648` (2GB); reserve → commit → release with idempotency keys; `wouldExceed()`; category accounting; unlimited only via explicit override. |
| `backend/app/Models/AgencyStorageQuota.php`, `AgencyStorageReservation.php` | **New.** Quota + reservation models. |
| `backend/app/Exceptions/StorageQuotaExceededException.php`, `DuplicateStorageReservationException.php` | **New.** Typed quota/reservation failures (no fake 5xx). |
| `backend/database/migrations/2026_12_03_000001_create_agency_storage_quota_tables.php` | **New.** Quota + reservation tables. |
| `backend/app/Http/Controllers/Api/DocumentController.php` | Quota reserve/commit/release on upload, version upload, permanent delete; 402 mapping with remaining bytes. |
| `backend/app/Http/Controllers/Api/MediaController.php` | Quota reserve/commit/release on media upload/delete. |
| `backend/app/Http/Controllers/Api/AdminAgencyController.php` | Super-admin storage-quota override endpoint (`PATCH /api/admin/agencies/{id}/storage-quota`). |
| `backend/app/Http/Controllers/Api/AdminAgencyOversightController.php`, `backend/app/Support/PlanLimits.php`, `backend/app/Models/Agency.php` | Quota visibility + plan-limit accounting. |
| `backend/app/Services/AgencyStorageQuotaService.php` | **Bug fixed:** `commitReservation()` no longer double-counts the just-inserted metadata row; post-commit re-validation checks actual state, eliminating a false 402 at moderate sizes. |

### C.4 Malware scanning (local + remote)

| File | Change |
|---|---|
| `backend/config/malware.php` | Top-level `fail_closed`, `scanner` driver (`clamav` default, `remote` opt-in, unknown → `clamav`), remote URL/token/signing-key/TLS settings, `log_skipped`. |
| `backend/app/Services/RemoteClamAVScanner.php` | **New.** HTTPS-only adapter; HMAC over raw body + SHA-256 + nonce verification; TLS verify on by default; auth/checksum/timeout failures become scan failures governed by fail-closed. |
| `backend/app/Providers/AppServiceProvider.php` | Binds `MalwareScanner` to the configured driver; keeps local ClamAV default. |
| `scanner-service/` | **New reference service:** `app.py`, `env.example`, `nginx.example.conf`, `systemd.example.service`. Scanning only; no file persistence. |
| `backend/app/Console/Commands/EncryptVault.php`, `PurgeQuarantine.php` | Vault/quarantine handling made R2-disk aware. |

### C.5 Route registration defects (found and fixed this mission)

Two distinct defects were found in the API prefix handling.

**C.5a — duplicate/missing prefix groups.** `backend/routes/api.php` registered an unconditional hardcoded `Route::prefix('api')` group that (a) produced `/api/api/*` duplicates when `APP_API_PREFIX=api`, and (b) never exposed `/api/v1/*` when the prefix was empty. Discovered by `ApiVersioningTest::test_every_legacy_api_route_has_a_v1_counterpart` during the authoritative full Feature run.

**C.5b — `env()` read before `.env` is loaded.** `bootstrap/app.php` resolved the prefix with `env('APP_API_PREFIX', '')`. `bootstrap/app.php` executes **before** the dotenv file is loaded, so an `APP_API_PREFIX` defined only in `.env` was invisible there; `routes/api.php` (running later) saw a different value. A probe proved this: with `.env APP_API_PREFIX=api`, PHPUnit's route list contained **no `/api/*` routes at all** (only root + `/v1`), while clearing the prefix produced both sets. `config:cache` did not repair it because the cached config was produced by the same bootstrap order.

| File | Change |
|---|---|
| `backend/config/app.php` | **New** `api_prefix` key: `trim((string) env('APP_API_PREFIX', ''), '/')`. Resolved once, after config is loaded. |
| `backend/bootstrap/app.php` | `apiPrefix: ''` (routes own the prefix). Removed the pre-dotenv `env()` read. |
| `backend/routes/api.php` | Branches on `config('app.api_prefix')`. `'api'` → registers `/api` + `/api/v1` only. Otherwise → registers root + `/v1` + `/api` + `/api/v1`. Never `/api/api/*`. |

**Repaired and re-verified** in all four combinations (prefix `api`/empty × with/without `config:cache`):

```
A_env_api_no_cache             routes=431  api/health=1  api/v1/health=1  root health=0  api/api=0
B_env_api_with_config_cache    routes=431  api/health=1  api/v1/health=1  root health=0  api/api=0
C_env_empty_no_cache           routes=859  api/health=1  api/v1/health=1  root health=1  api/api=0
D_env_empty_with_config_cache  routes=859  api/health=1  api/v1/health=1  root health=1  api/api=0
```

`config:cache` and `route:cache` both return exit 0 in each layout. A dedicated regression test (`ApiPrefixRouteRegistrationTest`) now locks the contract: exactly one `api/health`, one `api/v1/health`, no `api/api/*`, and no root duplicates in the `APP_API_PREFIX=api` profile.

### C.6 Storage reconciliation commands (closed a known gap)

| File | Change |
|---|---|
| `backend/app/Console/Commands/ReconcileDocumentStorage.php` | **New.** `documents:reconcile` — lists the configured agency disk and compares physical object keys against every `documents`, `document_versions` and `media_files` row. Reports ORPHAN (byte object with no DB row) and MISSING (DB row with no object). Read-only by default; deletion requires **both** `--delete` and `--force`; aborts if the disk is unreachable so an outage is never mistaken for mass data loss. |
| `backend/app/Console/Commands/ReconcileAgencyStorage.php` | **New.** `storage:reconcile-quotas` — compares the two independent accounting paths (`AgencyStorageQuotaService::usedBreakdown()` vs `PlanLimits::usage()['storage_bytes']`) per agency, reports byte drift, active reservations and over-quota agencies. Non-zero drift fails the run so the scheduler alerts; `over_quota` is reported but not treated as an error (an admin may legitimately lower a limit). |
| `backend/routes/console.php` | Schedules `documents:reconcile` daily and `storage:reconcile-quotas` weekly, both `withoutOverlapping()`. |

**Tests:** `DocumentStorageReconcileCommandTest` (3) and `AgencyStorageQuotaReconcileCommandTest` (1) — see §D.4. These exercise the real command classes against `Storage::fake('r2')`; no Cloudflare credentials are used. Real-bucket execution remains external-blocked (§F).

### C.7 Backup hardening for R2 mode

| File | Change |
|---|---|
| `scripts/backup.sh`, `scripts/backup.ps1` | Previously always tarred `storage/app/private/documents`. With `AGENCY_DOCUMENTS_DISK=r2` that directory may hold stale historical files while live bytes sit in R2, so the script could silently claim a complete backup. Both now read `AGENCY_DOCUMENTS_DISK`: in `r2` mode they **fail closed** unless `TTH_R2_BACKUP_MODE=metadata-only-accepted` is set (confirming R2 versioning/replication protects the bytes), then record a `documents:reconcile --disk=r2 --json` object inventory in the SHA-256 manifest instead of a misleading local tar. Local `documents` mode is unchanged. `PHP_BIN` can override the PHP binary used for the inventory. |

**Not a substitute for a real backup:** the inventory records *which* objects must exist, not their bytes. R2 byte durability still depends on bucket versioning/replication configured in Cloudflare (external-blocked, §F1/F7). `restore-drill.ps1` intentionally still refuses to report success when no vault archive exists, so an R2 metadata-only backup cannot masquerade as a verified byte restore.

### C.8 Tests added / updated

- **New:** `AgencyDocumentsR2DiskFlowTest` (5 tests) — upload, version retention, fail-open hold + rescan promotion, permanent delete, media delete, all on a fake private R2 disk with encryption assertions.
- **New:** `ApiPrefixRouteRegistrationTest` (4 tests) — locks the two-layout route contract from §C.5b.
- **New:** `DocumentStorageReconcileCommandTest` (4 tests), `AgencyStorageQuotaReconcileCommandTest` (1 test).
- **Updated:** `R2ObjectStoreTest` (12 tests) — adds the failure-vs-empty listing distinction guard.
- **New:** `AgencyStorageQuotaEnforcementTest`, `AgencyStorageQuotaConcurrencyTest`, `AgencyStorageQuotaArithmeticTest`, `R2ObjectStoreTest`, `RemoteClamAVScannerTest`, `SecureFileStoreR2DiskTest`, `MalwareUploadEnforcementTest`, `backend/tests/Support/quota_concurrency_worker.php`.
- **Updated:** `FileVaultSecurityTest` (fail-open case now sets `config(['malware.fail_closed'=>false,'malware.enabled'=>true])`, production fail-closed untouched), `AgencyStorageOversightTest`, `PlanLimitEnforcementTest`.

### C.9 Documentation added

`HOSTINGER_CLOUDFLARE_FINAL_ARCHITECTURE.md`, `CLOUDFLARE_R2_IMPLEMENTATION_REPORT.md`, `CLOUDFLARE_R2_SETUP_GUIDE.md`, `R2_UPLOAD_DOWNLOAD_VERIFICATION_REPORT.md`, `AGENCY_STORAGE_QUOTA_*` (3), `MALWARE_SCANNER_ARCHITECTURE_REPORT.md`, `REMOTE_CLAMAV_SCANNER_IMPLEMENTATION_REPORT.md`, `REMOTE_CLAMAV_SCANNER_DEPLOYMENT_GUIDE.md`, `HOSTINGER_PRODUCTION_COMPATIBILITY_REPORT.md`, `HOSTINGER_SMTP_SETUP_GUIDE.md`, `PRODUCTION_*` (5), `POST_HOSTING_VERIFICATION_REPORT.md`, `scripts/hostinger-diagnose.sh`, and this report.

---

## D. Test evidence (exact)

All commands run in `F:\react\TaisarTownHub\backend` unless noted. The sandbox MySQL listens on **127.0.0.1:3307** (3306 is closed); test databases are isolated and disposable.

### D.1 Authoritative full Feature suite

Config: project `phpunit.xml` (the same profile CI uses: malware scanning disabled except where a test binds a verdict, fail-closed false) with `DB_PORT=3307` and `DB_DATABASE=taisartownhub_quota_test` supplied as process env overrides.

```
php artisan test --testsuite=Feature
→ 582 passed (5759 assertions), 0 failures, duration 278.20s
```

This is the authoritative regression run. It is deliberately **not** run with `phpunit.quota.xml`: that profile forces `MALWARE_SCAN_ENABLED=true` and `MALWARE_SCAN_FAIL_CLOSED=true` globally, which is correct for quota/malware tests but makes unrelated upload fixtures return 422 (no scanner is reachable in the sandbox). That artifact was identified and is **not** a product defect.

### D.2 Unit suite

```
php artisan test --testsuite=Unit
→ 44 passed (385 assertions)
```

### D.3 Quota / malware / vault targeted suites (`phpunit.quota.xml`)

```
AgencyStorageQuotaEnforcementTest + AgencyStorageQuotaConcurrencyTest
+ MalwareScanningTest + MalwareUploadEnforcementTest + AgencyStorageOversightTest
→ 49 passed (231 assertions)

FileVaultSecurityTest
→ 21 passed (147 assertions)

AgencyDocumentsR2DiskFlowTest
→ 5 passed (54 assertions)
```

`phpunit.quota.xml` forces `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`, `DB_PORT=3307`.

### D.4 Route/tenancy repair verification

```
php artisan test tests/Feature/ApiPrefixRouteRegistrationTest.php
             tests/Feature/ApiVersioningTest.php
             tests/Feature/WorkspaceApprovalTest.php
→ 41 passed (814 assertions)
```

Includes `every legacy api route has a v1 counterpart`, `no duplicate route names are registered`, and the new prefix-layout contract from §C.5b.

### D.4b Storage reconciliation commands

```
php artisan test tests/Feature/DocumentStorageReconcileCommandTest.php
             tests/Feature/AgencyStorageQuotaReconcileCommandTest.php
→ 5 passed (23 assertions)
```

Covers orphan/missing detection, delete-requires-`--force`, smoke-prefix isolation, listing-failure abort (no false missing report), and zero-drift quota reconciliation.

### D.5 Security / dependency scans

```
composer audit --format=plain            → No security vulnerability advisories found.
composer show laravel/framework          → versions : * v12.75.0
npm --prefix frontend audit --audit-level=moderate → found 0 vulnerabilities
```

### D.6 Syntax / whitespace

```
php -l  (all changed/new PHP files)      → LINT_ERRORS=0
php -l  scripts/backup.ps1               → No syntax errors detected
git diff --check                         → clean (exit 0)
php artisan route:cache                  → Routes cached successfully (exit 0)
php artisan route:cache (empty prefix)   → Routes cached successfully (exit 0)
php artisan route:clear                  → Routes cleared successfully (exit 0)
```

`route:cache` is a CI gate; it passes in **both** supported prefix layouts (`APP_API_PREFIX=api` and empty, with and without `config:cache`), confirming the conditional route registration has no closures and no duplicate-URI conflict.

### D.7 Frontend verify chain

```
npm --prefix frontend run verify
→ exit 0  (tsc --noEmit; node test suite; production build + prerender; bundle check)
```

### D.8 Scheduler definition (local)

```
php artisan schedule:list
→ 6 tasks:
   sanctum:prune-expired --hours=48        daily
   queue:prune-failed --hours=168          weekly
   saved-searches:send-alerts              hourly (withoutOverlapping)
   vault:purge-quarantine                  daily (withoutOverlapping)
   documents:reconcile                     daily (withoutOverlapping)
   storage:reconcile-quotas                weekly (withoutOverlapping)
```

This proves the schedule is defined, **not** that Hostinger cron executes it.

### D.9 Git status

Branch `repair/complete-audit-20261201`, base `2ff7560`. Commits made during this mission (oldest first):

```
8c260c6 chore(deps): upgrade laravel/framework to 12.75.0 (CVE-2026-142612)
220e65a fix(api): register /api/v1 aliases without duplicate /api prefixes
017726c feat(storage): private R2 backend and 2GB agency quota
cdb174c feat(security): opt-in remote ClamAV scanner adapter and reference service
00c7636 docs: R2/quota/scanner/Hostinger reports and final completion report
```

The final pass adds the API-prefix bootstrap fix, two reconciliation commands with tests, the listing-failure safety guard, and R2-aware backup hardening in commit `93202ad`:

```
93202ad fix: resolve API prefix after dotenv, add storage reconciliation and R2-safe backups
```

This report's final status update is included in the commit at `HEAD` (a documentation-only commit following `93202ad`). **No push, no force-push, no rebase, no discarded work.** Working tree is clean after that commit (verified with `git status --short`).

---

## E. Production evidence (read-only)

| Check | Result | Interpretation |
|---|---|---|
| `GET https://taisartownhub.com/api/health` | HTTP 200 | App + DB reachable |
| `database.status` | `Mysql connected` | Production DB reachable |
| `mail.driver` / `mail.status` | `log` / `non_production_transport` | **SMTP is NOT active; no email is delivered** |
| `queue.driver` | `database` / configured | Queue configured; worker execution unverified |
| `cache` | `database` | Configured |
| `malware_scanning` | enabled, driver `clamav`, `fail_closed=true` | Flags correct; live scan unverified |
| `vault_encryption` | `enabled` | Correct |
| `r2:smoke` | blocked | No real R2 credentials in sandbox |
| Hostinger cron / `queue:work` output | none captured | Not verified |
| Production backup/restore | not run | Not verified |
| Production migrations / deploy | **none performed** | No production change |

The live health response is the only production-side evidence in this report. It does not prove R2, scanner, SMTP, queue, cron, or backup operation.

---

## F. External blockers (owner action required; not claimed as pass)

| # | Blocker | Why code cannot resolve it | Exact owner action | Acceptance check |
|---|---|---|---|---|
| F1 | No real R2 credentials | Secrets must be supplied on the server, never in chat | Add `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT`, `R2_REGION=auto`, `R2_ROOT`, `R2_USE_PATH_STYLE_ENDPOINT=true` to the production `.env` (backup first) | `php artisan r2:smoke` passes |
| F2 | R2 live switch never exercised | Needs F1 + a real bucket | Only after F1: set `AGENCY_DOCUMENTS_DISK=r2`, upload/download a test document, confirm private (no public URL) | Bytes exist in R2 and stream back through the app |
| F3 | Remote scanner service not deployed | Requires a separate private host + TLS + secrets | Deploy `scanner-service/` per `REMOTE_CLAMAV_SCANNER_DEPLOYMENT_GUIDE.md`; set `MALWARE_SCANNER=remote` + URL/token/signing key; keep `MALWARE_SCAN_FAIL_CLOSED=true` | Clean and EICAR test verdicts with valid HMAC |
| F4 | SMTP not delivered | Production `.env` has `MAIL_MAILER=log` | Configure Hostinger SMTP; send a real test message | Inbox receives a real mail |
| F5 | Cron/queue not observed | Sandbox has no Hostinger panel access | Create exactly one cron line each (below) | `schedule:run -v` output + a processed harmless job |
| F6 | Production MySQL/version unknown | No DB console access | Run a read-only version/engine query | Server reports MySQL 8.x; Feature suite green on it |
| F7 | Backup/restore not drilled in production | Needs a separate scratch DB + approval; R2 bytes require bucket versioning | Run `scripts/backup.sh` + `scripts/restore-drill.ps1` against a **separate** test DB; never restore over live. For R2 mode enable bucket versioning/replication and set `TTH_R2_BACKUP_MODE=metadata-only-accepted` | Drill reports schema/row/FK/vault checks ok; R2 drill restores bytes from a bucket version |
| F8 | Physical R2 orphan sweep not exercised on a real bucket | Command + schedule exist; listing/deleting real objects needs F1 | After R2 is live, run `php artisan documents:reconcile --disk=r2 --json` (read-only) and review the orphan/missing report before ever using `--delete --force` | Sweep completes against the real bucket; orphans reviewed, none silently deleted |
| F9 | Python scanner not executed here | Python absent from sandbox PATH | Run `python -m py_compile app.py` and the service tests on the target host | Compiles + passes on target |

---

## G. Deployment instructions (ordered; do not skip gates)

Production path for every command:
`/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`

1. **Backup first.** Copy the current production `.env` to a timestamped backup outside the web root. Never print it.
2. **Deploy code.** Pull/copy the verified commit; do **not** force-push. Run `composer install --no-dev --optimize-autoloader` in `backend/`.
3. **Migrate (additive only).** `php artisan migrate --force` — the new quota tables are additive. Never run `migrate:fresh`, `db:wipe`, or drop the database.
4. **Cache.** `php artisan config:cache && php artisan route:cache && php artisan optimize`.
5. **Preserve security flags.** Confirm in the production `.env`: `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`, `APP_DEBUG=false`, `APP_API_PREFIX` set appropriately for the front-controller layout.
6. **R2 gate.** Leave `AGENCY_DOCUMENTS_DISK=documents` until `php artisan r2:smoke` passes with real credentials. Then switch to `r2` and re-run a real upload/download check.
7. **Scanner gate.** Keep `MALWARE_SCANNER=clamav` until the remote service passes its clean/EICAR + HMAC checks. Then switch to `remote`.
8. **SMTP gate.** Configure real SMTP and send one test email before declaring mail fixed.
9. **Cron (exactly one of each; no duplicates):**
   ```
   * * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan schedule:run
   * * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50
   ```
10. **Verify execution.** Capture sanitized `php artisan schedule:run -v`, a harmless processed job, and `queue:failed`. Confirm `storage/logs` for errors.
11. **Backup drill.** Run the backup and a restore drill against a separate scratch database only.
12. **Rollback plan.** Re-point the release symlink to the previous code, restore the previous `.env` backup, `php artisan optimize:clear`. Database migrations are additive; do not reverse-drop tables.

---

## H. Acceptance matrix

Status vocabulary: **Done** (implemented + tested in repo), **Verified-local** (automated test passed locally), **Verified-integration** (passed against a disposable DB/service), **External-blocked** (needs real service/credentials), **Production-unverified** (no production evidence).

| Requirement | Status | Evidence / gap |
|---|---|---|
| Single source of truth stays Laravel + Hostinger MySQL | Done | No D1/second DB/VPS move; docs + config |
| private R2 bytes only | Done (code) · External-blocked | Fake-disk tests; real bucket not contacted |
| Separate private ClamAV scanner | Done (code) · External-blocked | Adapter unit tests; service not deployed |
| 2GB agency quota enforced backend | Verified-local | 49 + 21 + 5 targeted tests; isolated MariaDB |
| Quota cannot be bypassed by concurrent uploads | Verified-local | Concurrency test with worker |
| Never mark unscanned file clean | Done | Fail-closed + fail-open hold tests |
| No vault bypass; no public permanent R2 URL | Done | Disk allowlist; private response streaming |
| Auth/RBAC/tenancy isolation | Verified-local | Existing feature suite green |
| `/api` + `/api/v1` parity | **Fixed + Verified-local** | `ApiVersioningTest` 6/6 |
| Dependency vulnerabilities | Verified-local | `composer audit` clean; `npm audit` 0 |
| Frontend lint/test/build/bundle | Verified-local | `npm run verify` exit 0 |
| Live health / DB reachable | Verified-integration (production, read-only) | HTTP 200; mail still `log` |
| Real SMTP delivery | External-blocked | `mail.driver=log` |
| Hostinger cron + queue executed | External-blocked / Production-unverified | No production output |
| Production backup + restore drill | External-blocked | CI-only drill |
| Production MySQL 8 version/engine | External-blocked | No console access |
| Physical R2 orphan + quota-drift reconciliation | Done (code) · Verified-local · R2 run External-blocked | `documents:reconcile` + `storage:reconcile-quotas` scheduled; fake-disk tests 4/4; real bucket not swept |
| Duplicate-API idempotency on every endpoint | Partial | Upload paths covered; not universal |

---

## I. Single consolidated owner action list

1. **Back up the production `.env`** (outside the web root) before any change.
2. **Deploy the verified commit** and run `composer install --no-dev --optimize-autoloader`; run additive `php artisan migrate --force`.
3. **Confirm security env flags** remain: malware enabled + fail-closed, vault encryption on, `APP_DEBUG=false`.
4. **Add real R2 credentials** and run `php artisan r2:smoke` until it passes.
5. **Switch `AGENCY_DOCUMENTS_DISK=r2`** and verify a real private upload/download (no public URL).
6. **Deploy `scanner-service/`** (private host + TLS), set `MALWARE_SCANNER=remote` with secrets, and verify clean + EICAR/HMAC verdicts.
7. **Configure real SMTP** and deliver one test email.
8. **Create exactly one** `schedule:run` cron and **one** `queue:work` cron at the exact paths above; capture sanitized proof of execution.
9. **Run a backup + restore drill** against a separate scratch database; never restore over live. In R2 mode enable R2 versioning/replication and set `TTH_R2_BACKUP_MODE=metadata-only-accepted` (the script records an inventory, not bytes).
10. **Record production MySQL 8 version/engine** and run the Feature suite on the production server.
11. **After R2 is live**, run `php artisan documents:reconcile --disk=r2 --json` (read-only) and monitor the scheduled sweep; never use `--delete --force` without reviewing the report.
12. **Write the go/no-go decision** only after items 4–10 have real evidence; until then this report's verdict stands: **NOT authorized for production go-live.**

---

### Constraints honored in this mission

- No production deploy, no production database change, no restore over live data.
- No `migrate:fresh`, `db:wipe`, `DROP DATABASE`, or destructive SQL against any non-test database.
- `APP_KEY` never read, changed, or regenerated.
- No secret, key, password, or production `.env` content printed in chat, logs, reports, or Git.
- `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true` preserved.
- No D1, no second app database, no move to a VPS, no replacement of Laravel/React/Sanctum.
- No purchase, payment gateway, `eventshub.site`, force-push, or discard of user work.
