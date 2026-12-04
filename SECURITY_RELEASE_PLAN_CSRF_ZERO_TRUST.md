# Security Release Plan — CSRF/Session + Zero-Trust (2026-12-04)

**Status:** Prepared, **not executed**. Production has **not** been deployed by this plan.
**Branch:** `repair/complete-audit-20261201`
**Release commits:** `164246f` (ZT-01/ZT-02), `758113b` (CSRF/session + security tests), `835ca15` (docs EOF only)
**Base currently on remote before release:** `0f0d33d`

This plan covers only the security changes above. It does **not** change `APP_KEY`, production
secrets, database data, storage architecture, R2 configuration, or malware-scanner configuration.

---

## 1. What changes in production behaviour

1. **Sanctum stateful CSRF** — `$middleware->statefulApi()` enables Laravel's
   `ValidateCsrfToken` + `AuthenticateSession` + encrypted cookies for first-party stateful
   requests from `SANCTUM_STATEFUL_DOMAINS`. Pure `Authorization: Bearer` API calls are unchanged.
2. **Frontend** — `apiFetch` reads the `XSRF-TOKEN` cookie and sends `X-XSRF-TOKEN` on
   state-changing requests (unless a CSRF header is already set) and uses
   `credentials: 'same-origin'`.
3. **ZT-01** — only a Super Admin may create or modify Super Admin accounts.
4. **ZT-02** — MFA verification alias `v1/auth/mfa/...` is exempted correctly from the MFA gate.
5. **No schema change** — these commits add **no migrations**. Rollback is code-only.

## 2. Hard non-negotiables

- Do **not** read, print, change, or regenerate `APP_KEY`.
- Do **not** print or commit `.env`, keys, passwords, tokens, or customer data.
- Do **not** run `migrate:fresh`, `db:wipe`, `DROP DATABASE`, or destructive SQL.
- Do **not** disable CSRF, weaken cookies, or bypass MFA to "make it work".
- Do **not** change `MALWARE_SCAN_ENABLED`, `MALWARE_SCAN_FAIL_CLOSED`,
  `FILE_VAULT_ENCRYPTION`, R2 disk, or scanner mode.
- Keep **exactly one** `schedule:run` cron and **exactly one** `queue:work` cron.
- No force-push, no rebase of pushed history, no discarded work.
- Do not touch `eventshub.site`.

## 3. Pre-flight (owner approval required)

- [ ] Owner approves a maintenance window and this release plan.
- [ ] Confirm CI is green on `835ca15` and local/remote HEAD match:
  `git ls-remote origin refs/heads/repair/complete-audit-20261201`.
- [ ] Confirm the production baseline is healthy **before** deploy:
  `php artisan app:production-check --no-ansi` (expect 23 passed / 0 failures).
- [ ] Capture baseline: `/api/health`, `/api/v1/health`, `/api/up`, `/up` = 200.
- [ ] Record current deployed commit/artifact hash (for rollback).
- [ ] Confirm no unrelated uncommitted changes will be deployed.

## 4. Backup (mandatory, before any code change)

- [ ] Create an encrypted database backup on the server using the existing backup procedure.
- [ ] Copy it **off-server** and verify SHA-256.
- [ ] Back up the current application code/artifact (or record the exact deployed commit).
- [ ] Back up `backend/.env` locally on the server **without printing it**
      (e.g. `cp -p .env .env.backup.$(date -u +%Y%m%dT%H%M%SZ)`).
- [ ] Verify the backup is readable/restorable per `PRODUCTION_BACKUP_RESTORE_PLAN.md`.
- [ ] **Do not** restore over live; restore drills use a separate scratch DB only.

If backup or verification fails: **stop**. Do not deploy.

## 5. Staging rehearsal (recommended, separate environment)

- [ ] Deploy `835ca15` to staging with a copy of production-shaped config
      (`SANCTUM_STATEFUL_DOMAINS`, `SESSION_*`), **not** production secrets.
- [ ] Run the post-deploy matrix in §8 against staging.
- [ ] Specifically prove both paths:
  - Bearer token: login → MFA → authenticated API call → logout (unchanged).
  - Stateful cookie: obtain `XSRF-TOKEN`, call a state-changing endpoint with the header
    (accepted), and without it (rejected **419**).
- [ ] Confirm no regression in agency documents (uploads remain fail-closed `422` while the
      external scanner is not configured).

## 6. Production deployment (manual, not automated)

Hostinger disables `proc_open`/`exec`/`shell_exec`; composer scripts must be skipped.

1. Put the app in a safe deploy state (no schema migrations are expected).
2. Deploy the backend code at `835ca15` using the existing Hostinger release process,
   **preserving** `.env`, `storage/`, and uploaded files.
3. Install dependencies without scripts:
   ```bash
   composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
   php artisan package:discover
   ```
4. Rebuild caches (preserve environment values; do not edit them):
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
5. Deploy the matching frontend static build through the existing static-release process.
6. Verify (read-only) that the stateful domain list includes the production host:
   ```bash
   php artisan config:show sanctum
   ```
   Expect `taisartownhub.com` (from `SANCTUM_STATEFUL_DOMAINS` or the app URL). If it is absent,
   **stop and fix configuration only** — do not disable CSRF.
7. Confirm cron entries are still exactly one `schedule:run` and one `queue:work`.

## 7. Config values to verify (never alter blindly)

| Key | Expected |
|---|---|
| `APP_KEY` | unchanged (never print) |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `SESSION_DRIVER` | `database` (unchanged) |
| `SESSION_SECURE_COOKIE` | `true` under HTTPS |
| `SESSION_SAME_SITE` | `lax` |
| `SESSION_HTTP_ONLY` | `true` |
| `SANCTUM_STATEFUL_DOMAINS` | includes `taisartownhub.com` |
| `MALWARE_SCAN_ENABLED` | `true` |
| `MALWARE_SCAN_FAIL_CLOSED` | `true` |
| `FILE_VAULT_ENCRYPTION` | `true` |
| `MALWARE_SCANNER` | `clamav` (unless the remote scanner is fully verified) |
| `AGENCY_DOCUMENTS_DISK` | `documents` (R2 not activated) |

## 8. Post-deployment verification matrix

Run with isolated test accounts and harmless files only; remove test rows/files and restore
baseline counts afterward.

| Check | Expected |
|---|---|
| `/api/health`, `/api/v1/health` | 200 |
| `/api/up`, `/up` | 200 |
| `app:production-check` | 23 passed / 0 warnings / 0 failures |
| Bearer login + MFA + `/api/auth/me` + logout | success; token revoked after logout |
| Invalid/expired Bearer token | 401 |
| Suspended account | 403 |
| Agency role hitting `/api/admin/*` | 403 |
| Non-Super-Admin creating/altering `super_admin` | 403 |
| Cross-agency document/download/profile access | 404/403, no data leak |
| Stateful POST **without** CSRF header | 419 (rejected) |
| Stateful POST **with** valid `X-XSRF-TOKEN` | accepted |
| Auth brute force (`api.auth`) | 429 |
| Document upload with scanner unavailable | 422, quarantined, never marked clean |
| Cron/queue | exactly one each; harmless job drains |
| Logs | no new 500s / CSRF error storm |
| Frontend key pages | load; authenticated flows work |

If any security check fails, **do not** weaken the control — roll back or fix forward.

## 9. Rollback (code-only)

There are **no migrations** in this release, so rollback does not touch data.

1. Redeploy the previous verified artifact/commit (`0f0d33d` or the recorded baseline).
2. `php artisan optimize:clear`, then rebuild caches per §6.4.
3. Leave `.env`, database, R2, and scanner configuration untouched.
4. Verify `/api/health`, `/api/up`, `/up`, `app:production-check`, and Bearer login.
5. For a Git-based fix, use `git revert <commit>` and a normal push — **never** force-push.
6. Restore the database backup **only** if data corruption is proven; never restore over live
   without an approved incident procedure.

## 10. Out of scope / unchanged blockers

- Cloudflare R2: still missing credentials/access; uploads stay fail-closed.
- Remote ClamAV: still requires an owner-provisioned private host; `MALWARE_SCANNER=remote`
  is **not** set.
- No payment/paid service changes; no hosting architecture change; `eventshub.site` untouched.

## 11. Sign-off

- [ ] Backup verified off-server
- [ ] Staging (if used) passed §8
- [ ] Owner approved production window
- [ ] Production deployed at `835ca15`
- [ ] §8 passed with evidence captured (no secrets)
- [ ] Rollback artifact confirmed available
- [ ] Report updated with actual deploy result
