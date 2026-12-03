# Production External Blockers Report — TaisarTownHub

**Date:** 2026-12-03  
**Repository:** `F:\react\TaisarTownHub` (`repair/complete-audit-20261201` @ `2ff7560b07256b475a203ac54ccfaaa4061397a7`, dirty worktree preserved)  
**Scope:** Repository inspection + blocker documentation only. **No production deployment. No production `.env` modified. No migrations run on production. No secrets exposed. No payment/purchase. No security controls disabled.**

## Status legend

- **Completed** — implemented in repository.
- **Verified locally** — exercised in local/simulated tests; not production.
- **Verified on production** — confirmed on live Hostinger production with evidence.
- **Requires credentials** — needs secret/config values not available here.
- **Requires manual dashboard action** — needs Hostinger/Cloudflare/admin UI action.
- **Requires external service** — depends on third-party service/provider.
- **Blocked by hosting limitations** — current Hostinger shared hosting cannot satisfy it as-is.

## 1. Executive verdict

**NOT production-ready. Do not claim 100% completion.**

The codebase has strong local/repo-level preparation: private R2 integration, 2GB agency quota enforcement, malware fail-closed pipeline, vault encryption, queue/scheduler config, backup scripts, and readiness checks. However, production external blockers remain unresolved: real malware scanner on Hostinger, real R2 credentials/connectivity, SMTP delivery, cron/queue execution evidence, backup/restore evidence, and production DB compatibility verification on the actual Hostinger engine/version.

## 2. External blocker matrix

| # | Blocker | Current evidence | Status | Owner action |
|---:|---|---|---|---|
| 1 | Real malware scanner unavailable on Hostinger shared production | ClamAV adapter exists; live health reports malware enabled/fail-closed, but no real clamd/clamscan/scan verdict evidence on production. Docker compose includes ClamAV for VPS/Docker; shared hosting cannot run daemon. | **Blocked by hosting limitations; Requires external service or hosting upgrade; Requires manual dashboard action** | Choose Option C (VPS/Docker ClamAV) or approved private scan service; validate EICAR/clean/fail-closed before go-live. See `MALWARE_SCANNER_ARCHITECTURE_REPORT.md`. |
| 2 | Cloudflare R2 not connected | `r2:smoke` blocked for missing config; no R2 creds/bucket; `AGENCY_DOCUMENTS_DISK=documents`. | **Requires credentials; Requires manual dashboard action; Requires external service** | Create private bucket + scoped token, configure server env, run `r2:smoke`, only then consider `AGENCY_DOCUMENTS_DISK=r2`. See `CLOUDFLARE_R2_SETUP_GUIDE.md`. |
| 3 | SMTP not active / no actual delivery | Live health: `mail.driver=log`, `non_production_transport`. | **Requires credentials; Requires manual dashboard action** | Set only `MAIL_*` vars, rebuild cache, verify health, send real test/verification/reset/queued mail. See `HOSTINGER_SMTP_SETUP_GUIDE.md`. |
| 4 | Cron/queue not production-verified | Schedule/queue code and local `schedule:list` exist; no production `schedule:run`, `queue:work`, failed_jobs/jobs evidence. | **Requires manual dashboard action** | Verify two hPanel cron entries, no duplicates, run sanitized verification commands and harmless queue test. See `PRODUCTION_CRON_QUEUE_VERIFICATION_GUIDE.md`. |
| 5 | Backups/restore not production-verified | Backup scripts exist; no production backup schedule/location/integrity/restore drill evidence. Quarantine/public/R2 backup gaps. | **Requires manual dashboard action; Requires external service** | Confirm Hostinger backups, run backup with checksums, offsite copy, restore drill into isolated scratch DB. See `PRODUCTION_BACKUP_RESTORE_PLAN.md`. |
| 6 | Production DB engine/version compatibility unverified | App configured for MySQL; local isolated verification ran on MariaDB 10.4.32, not production MySQL 8/Hostinger actual engine. | **Requires manual dashboard action; Blocked** | Identify actual Hostinger DB version; run isolated compatibility tests on same engine/version before production migration. |
| 7 | Production deployment/migration not authorized | Additive quota migration and R2 code ready in repo; no production composer install/config cache/migrate. | **Requires manual dashboard action** | After all blockers pass, follow deployment gate and authorized rollout only. |
| 8 | Full production security/runtime evidence missing | `app:production-check` local is not production; no production strict readiness pass. | **Requires manual dashboard action** | Run `php artisan app:production-check` on production after authorized config; capture evidence. |

## 3. Production database compatibility assessment

| Check | Observation | Status | Required action |
|---|---|---|---|
| Laravel DB drivers | `config/database.php` supports `mysql` and `mariadb`; default `mysql`, utf8mb4, strict true. | Completed | Confirm actual Hostinger connection driver/version. **Requires manual dashboard action** |
| Local isolated verification | Quota feature/concurrency tests passed on isolated MariaDB 10.4.32; not production MySQL 8. | Verified locally (MariaDB 10.4.32 only) | Re-run on same engine/version as production. |
| JSON columns | Laravel migrations/models in ecosystem commonly use JSON; MariaDB/MySQL 8 support differs in functions/indexing/validation edge cases. | **Requires manual dashboard action** | Inspect migrations for `json`, generated columns, fulltext, check constraints on actual engine. |
| Foreign keys/unique constraints | Quota tables use FKs to `agencies`/`users`, unique token, indexes. Requires InnoDB and compatible FK behavior. | Completed in code; **not verified on production engine** | `SHOW ENGINE INNODB STATUS`/table checks on staging-equivalent DB. |
| Locking/transactions | `AgencyStorageQuotaService` uses `DB::transaction` + `lockForUpdate` on agency row. Works on InnoDB; behavior depends on isolation level/indexing/engine. | Verified locally on MariaDB | Validate on production MySQL/MariaDB version with concurrency test. |
| Migration safety | Quota migration is additive; `down()` intentionally no-op. No destructive SQL in code. | Completed | Take verified backup before `php artisan migrate --force`; never use migrate:fresh/db:wipe. |
| Charset/collation | utf8mb4/utf8mb4_unicode_ci configured. | Completed | Confirm production DB charset/collation defaults. |

### Isolated production-compatibility test plan (must run on actual engine/version)

1. Provision separate scratch DB on same engine/version as Hostinger production. **Requires manual dashboard action**.
2. Load schema from migrations on clean scratch DB; record any SQL errors.
3. Run `php artisan migrate:status`, `CHECK TABLE` for critical tables (`agencies`, `documents`, `document_versions`, `media_files`, `agency_storage_quotas`, `agency_storage_reservations`, `jobs`, `failed_jobs`, `job_batches`).
4. Run Unit suite and targeted Feature suites: quota enforcement, quota concurrency (2-process), file vault/malware/tenant, plan limits, backup/restore related smoke.
5. Verify `lockForUpdate` contention behavior and reservation uniqueness under concurrency.
6. Verify JSON/UUID/foreign key/index behavior on that engine.
7. Capture sanitized evidence; destroy scratch DB after verification.

## 4. Deployment gate checklist (all must pass before deployment)

| Gate | Pass criteria | Status |
|---|---|---|
| Backups | Verified DB + private files + quarantine + public storage + `.env` backup; checksums; offsite; restore drill on isolated scratch DB. | Requires manual dashboard action; Requires external service |
| DB compatibility | Actual Hostinger engine/version identified; isolated compatibility tests pass. | Requires manual dashboard action |
| Malware scanner | Real scanner reachable; EICAR rejected; clean scan verdict stored; fail-closed remains true; no bypass. | Blocked by hosting limitations / Requires external service |
| R2 | Private bucket/scoped token; `r2:smoke` pass; no public access; controlled upload/download/delete/rescan test; `AGENCY_DOCUMENTS_DISK=r2` only after pass. | Requires credentials; Requires manual dashboard action |
| SMTP | `mail` not log; actual test/verification/reset/queued mail delivered. | Requires credentials; Requires manual dashboard action |
| Cron/Queue | Exactly two cron entries; schedule:run and queue:work evidence; harmless job processed; failed_jobs inspected. | Requires manual dashboard action |
| Quota | Production-like MySQL/MariaDB migration and quota/concurrency tests pass; admin limits/usage endpoints verified. | Requires manual dashboard action |
| Security config | `APP_DEBUG=false`, `APP_ENV=production`, HTTPS, CORS/Sanctum/session secure, `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`, `APP_KEY` unchanged. | Requires manual dashboard action |
| Readiness command | `php artisan app:production-check` passes on production (warnings reviewed; strict before go-live). | Requires manual dashboard action |
| Observability | `/api/health` green for DB/queue/cache/mail/malware/vault; sanitized logs checked. | Requires manual dashboard action |
| Rollback | Previous artifact, DB backup, file backup, R2 inventory, and rollback steps ready. | Requires manual dashboard action |

## 5. Reports produced

- `MALWARE_SCANNER_ARCHITECTURE_REPORT.md` — scanner pipeline, A/B/C options, safest recommendation, validation plan.
- `CLOUDFLARE_R2_SETUP_GUIDE.md` — private bucket/token/env/smoke test setup.
- `HOSTINGER_SMTP_SETUP_GUIDE.md` — safe MAIL_* update, cache rebuild, delivery tests.
- `PRODUCTION_CRON_QUEUE_VERIFICATION_GUIDE.md` — cron entries, scheduler/queue/failed_jobs verification.
- `PRODUCTION_BACKUP_RESTORE_PLAN.md` — backup/restore/retention/checksum/isolated restore/rollback.
- `PRODUCTION_EXTERNAL_BLOCKERS_REPORT.md` — this consolidated blocker/gate report.

## 6. Prioritized manual action list for the website owner

1. **Decide malware scanning architecture (highest priority).** Hostinger shared hosting cannot run local ClamAV daemon reliably. Choose: upgrade to VPS/Docker with ClamAV (recommended/safest fit) or approve a private/external scanning service after privacy/legal review. Do **not** disable fail-closed scanning. *Requires manual dashboard action; Requires external service or hosting upgrade.*
2. **Confirm actual Hostinger production DB engine/version.** In hPanel/phpMyAdmin/SSH, capture MySQL/MariaDB version. Run isolated compatibility and quota/concurrency tests on the same engine/version before any production migration. *Requires manual dashboard action.*
3. **Create/verify production backup system.** Confirm Hostinger backup schedule/location/retention, run a fresh DB+files+quarantine+public backup with SHA256 checksums, copy offsite encrypted, and perform restore drill into a separate scratch DB. Never restore over production. *Requires manual dashboard action; Requires external service.*
4. **Configure SMTP credentials securely.** Confirm `noreply@taisartownhub.com` mailbox access, update only `MAIL_*` in production `.env`, backup `.env` first, rebuild config cache, verify `/api/health` mail is smtp, and test real verification/reset/queued email delivery. *Requires credentials; Requires manual dashboard action.*
5. **Verify Hostinger cron and queue.** Ensure exactly two cron entries (schedule:run and queue:work database with `--stop-when-empty --tries=3 --timeout=45 --max-time=50`), no duplicates, correct PHP path. Capture schedule:run/queue:work/failed_jobs evidence and process one harmless queued job. *Requires manual dashboard action.*
6. **Provision Cloudflare R2 private bucket and scoped token.** Create private bucket, disable public access, create bucket-scoped Object Read & Write token, configure server-side `R2_*` env vars, run `php artisan r2:smoke`. Keep `AGENCY_DOCUMENTS_DISK=documents` until smoke and controlled tests pass. *Requires credentials; Requires manual dashboard action; Requires external service.*
7. **Run production readiness gate on Hostinger (authorized window).** After above blockers resolved: backup, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force` (additive only, after backup), `config:clear/cache/optimize`, `queue:restart`, `app:production-check`, `/api/health`, controlled smoke tests. *Requires manual dashboard action.*
8. **Do not go live until evidence exists.** Every item above needs captured evidence. No "done" claims for SMTP, cron, queue, R2, scanner, backup/restore, or DB compatibility without production/staging-equivalent proof.

## 7. Final statement

**Production readiness: BLOCKED.** Repository preparation is substantial and locally verified in parts, but external credentials, hosting capabilities, dashboard actions, and real production evidence are still required before any production go-live claim.