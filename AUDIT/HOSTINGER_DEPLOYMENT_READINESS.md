# AUDIT — HOSTINGER DEPLOYMENT READINESS

Status vocabulary: `PASS`, `FIXED`, `PARTIAL`, `BLOCKED`, `PENDING OWNER DECISION`, `NOT TESTED`, `FAIL`. No production verification. **Release: NO-GO.**

## Known target (not re-measured live in this session)
- Hostinger Premium shared: PHP 8.3 (composer `^8.2`; repo unchanged); MariaDB 10.5 reported, **not re-measured**; Laravel 12; MariaDB source of truth. No production `.env` read. No target DB inspected. No `SELECT VERSION()` on Hostinger. **Target MariaDB 10.5 compatibility NOT TESTED**; local isolated test runtime was MariaDB 10.4.32 on port 3307 with 649 backend tests passing. No MySQL 8 claim.
- No assumed Redis, Docker, Supervisor, ClamAV daemon, persistent workers, shell/SSH, `proc_open`, `exec`, `shell_exec`. Shared profile separated.

## Code + template status
| Area | Status | Evidence / blocker |
|---|---|---|
| PHP | `PASS` | `composer.json` `php:^8.2`; tests on PHP 8.2 local; target 8.3 not re-run. `composer validate`. |
| Composer production deps | `PASS` local; `league/flysystem-aws-s3-v3`, `stripe`, Sanctum. Fresh `composer audit` reports no advisories. | no new deps. |
| **Composer setup safety `FIXED`** | no `artisan key:generate`; no auto `migrate --force`; no auto `migrate` in `post-create-project-cmd`; `composer setup` doesn't migrate. `APP_KEY` out-of-band. Migration explicit + backup + authorized. | `composer validate` PASS. |
| **Redis conflict `FIXED`** | shared `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`. | `cache`/`jobs`/`failed_jobs`/`sessions` migrations. Shared profile `backend/.env.hostinger-shared.example`. |
| Separate VPS profile `PRESERVED` | `deployment/hostinger-vps/.env.example` + `deployment/hostinger-vps/`. Redis/persistent workers only if actually available. | not production tested. |
| Database migration ordering | `PASS` local `RefreshDatabase` + full suite; no new application migration added. Production migration **NOT TESTED**. | Only the new empty local E2E DB was initialized with `migrate:fresh --seed --force` after an absence check. No `db:wipe`, `DROP`, or existing/production DB reset. |
| MariaDB 10.5 | `NOT TESTED`; no unsupported MySQL8-only feature added. Local isolated MariaDB 10.4.32 DB `taisartownhub_dc_test_20261204` on port 3307 passed the backend suite. | verify `SELECT VERSION()` on Hostinger. |
| **Canonical domain `FIXED`** | `APP_URL=https://taisartownhub.com`, `FRONTEND_URL`, `CORS`, `SANCTUM`, API `/api`, fallback `/api`. | no wildcard. |
| **Google callback `FIXED`** | `GOOGLE_REDIRECT_URI=https://taisartownhub.com/api/auth/google/callback`; route `GET /api/auth/google/callback`. | register exactly in Google Cloud; no provider created. |
| API prefix `/api`, `/api/v1`, `/api/api` historical | source reviewed; route tests. `APP_API_PREFIX` `api`. | `/api/api` alias restriction **NOT TESTED** production. |
| Frontend build | `npm run verify` PASS; `public_html`; no production deploy. | bundle guard. |
| Public storage | no public ERP; `documents` private; `public` separate. `php artisan storage:link` not executed; `R2_URL` not public. | private R2 `BLOCKED`. |
| Storage permissions | inspect only; not changed. `storage/` + `storage/app/private` + `quarantine` needs writable owner; not proven. | manual. |
| Upload dirs | no change; `storage/app/private/documents`, `quarantine`. not proven writable. | manual. |
| Cache/session | database; `APP_KEY` needed but not read; `config:cache`/`route:cache` documented; not executed production. | manual. |
| Queue | 4 `ShouldQueue` notifications + scheduled tasks; `QUEUE_CONNECTION=database`. No persistent worker assumed. Cron `queue:work --stop-when-empty` only if plan allows CLI; otherwise verify sync. `queue:restart`. | not proven. |
| Scheduler | `schedule:run` every minute + `sanctum:prune-expired`, `queue:prune-failed`, `saved-searches`, `vault:purge`, `documents:reconcile`, `storage:reconcile`. not proven. | manual. |
| Email | `MAIL_*` separate; `VerifyEmailLink`, `ResetPasswordLink`, `PasswordChangedNotification`, `SuspiciousLoginDetected`; queued. | no production email test. |
| CORS/CSRF/HTTPS | no wildcard; `SESSION_SECURE_COOKIE=true`; `VerifyCsrfToken`; `statefulApi`; no CSRF disable. `TrustProxies`. | production HTTPS not tested. |
| Debug/logging | `APP_DEBUG=false`, `LOG_LEVEL=warning`, no `APP_KEY` print. `CorrelationId`. | production not tested. |
| Payments | `PAYMENTS_ENABLED=false`, disabled gate. | owner decision. |
| Malware | `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `MALWARE_SCANNER=clamav`, `FILE_VAULT_ENCRYPTION=true`; no shared `proc_open`. | **BLOCKED** no scanner. `remote` optional + `MALWARE_REMOTE_*`. |
| R2 | private `r2` + `AGENCY_DOCUMENTS_DISK=documents`. `r2:smoke`. no public permanent URLs. | **BLOCKED** no credentials. |
| Backup/rollback | `PRODUCTION_BACKUP_RESTORE_*`, `SECURITY_RELEASE_PLAN...`, `AUDIT/HOSTINGER_ROLLBACK_GUIDE.md`. no backup/restore in this session. | **NOT TESTED**. |
| Deployment authorization | **NOT performed**. no DNS, no production migration, no secrets. | **NO-GO**. |

## Blockers
- R2 production `BLOCKED`. ClamAV production `BLOCKED`. MariaDB 10.5 target `NOT TESTED`. Shared-host CLI/cron `NOT TESTED`. Queue safe mode `NOT TESTED`. Production backup `NOT TESTED`. SMTP `NOT TESTED`. Google OAuth provider `BLOCKED`. Online payments `PENDING OWNER DECISION` disabled. No production deploy.
