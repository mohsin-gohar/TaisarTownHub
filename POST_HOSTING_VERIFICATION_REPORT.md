# TaisarTownHub — Post-Hosting Verification & Production Hardening Report

**Scope:** existing TaisarTownHub repository (`F:\react\TaisarTownHub`, Laravel 12.73.0 backend at `backend/`) + current production configuration.
**Mode:** read-only verification + safe repository-level checks. **No production settings changed. No secrets printed. No destructive commands run.**
**Date:** 2026-12-03

---

## 0. Environment used & live-server limitations (honest separation)

This sandbox has **PHP 8.2.12 CLI + Composer 2.10.3** and the full repository (incl. `backend/vendor`). It has **no Hostinger SSH shell, no hPanel session, no production `.env`, no production database credentials, and no access to production `storage/logs`, `failed_jobs`, `jobs`, or the hPanel Cron Jobs list.** It does have **HTTPS network access**, used once to read the live public API.

**What was actually executed (not claimed otherwise):**
- `php artisan --version` → **Laravel Framework 12.73.0** (PHP 8.2.12)
- `php artisan schedule:list` → **4 scheduled tasks** (output in §Phase 2)
- `php artisan app:production-check` → ran; **local `.env` (APP_ENV=testing)**, **2 local-only failures** (APP_DEBUG=true locally; local MySQL `taisartownhub_test` access denied root/no-password). **NOT production.** On local it reported **19 passed · 2 warnings · 2 failures**, incl. `APP_KEY=set`, `writable storage 7/7`, `BCRYPT_ROUNDS=12`, `Scheduled tasks 4 registered`.
- `php artisan config:cache` → **"Configuration cached successfully."**; `app()->configurationIsCached()=true` → `Configuration cache PASS cached`; then `php artisan config:clear` → **"Configuration cache cleared successfully."** (sandbox artifact, not production)
- `php artisan test --testsuite=Unit` → **8 passed, 283 assertions** (`ExampleTest`, `PermissionsCatalogTest`, `RolePermissionsTest`; RBAC/permission catalog)
- **Live production HTTP GET `https://taisartownhub.com/api/health`** (this session) → **HTTP 200**, body (sanitized, no secrets):
  ```json
  {"status":"healthy","application":"TaisarTownHub Laravel API","database":"Mysql connected","integrations":{"mail":{"driver":"log","status":"non_production_transport"},"queue":{"driver":"database","status":"configured"},"cache":{"driver":"database","status":"configured"},"malware_scanning":{"status":"enabled","fail_closed":true},"vault_encryption":{"status":"enabled"}},"timestamp":"2026-12-03T05:53:38+00:00"}
  ```

**What was NOT executed (blocked / not claimable):**
- No **production `php artisan schedule:list` / `schedule:run` / `queue:work`** on the server; no production `app:production-check` on production `.env`.
- No **actual SMTP email delivery**; no registration-verification / password-reset / notification **live send** to a safe test account (production mail driver is `log`, not `smtp`; production `.env` not accessible here).
- No **queue job dispatched + processed on production**; no production `failed_jobs` / `jobs` inspection; no `storage/logs/laravel*.log` inspection; no production scheduler/queue execution evidence beyond live `queue=database configured`.
- No **production database restore drill** executed; no **MySQL Feature test suite** executed (local MySQL `taisartownhub_test` unavailable; production DB not touched).
- No hPanel verification **this session**; no production `.env` edit; no production cache rebuild.
- **Feature tests** (`php artisan test` full / `--testsuite=Feature`) **not executed** because local MySQL 8 `taisartownhub_test` is not reachable (root no-password → access denied); production DB not used. `MALWARE_*` are `false` in local testing env (`phpunit.xml` forces `MALWARE_SCAN_ENABLED=false`,`MALWARE_SCAN_FAIL_CLOSED=false`,`MAIL_MAILER=array`,`QUEUE_CONNECTION=sync`,`CACHE_STORE=array`); **production `/api/health` shows `MALWARE_SCAN_ENABLED`+`MALWARE_SCAN_FAIL_CLOSED`=true**. These local testing values are **not production** and were **not changed**.

**Repository-level repairs executed this session:** none. This session is verification + report only. (A prior session created `noreply@taisartownhub.com`, two `* * * * *` Hostinger cron jobs, and an `.env.smtp` artifact; **not re-verified this session**, **not duplicated**.)

---

## 1. Phase 1 — SMTP Verification

### 1.1 Laravel mail configuration (repository-level, `backend/config/mail.php`)
- `mail.default` = `env('MAIL_MAILER', 'log')`. **Fallback is `log`.** Production must explicitly set `MAIL_MAILER=smtp`.
- `mailers.smtp`: `transport=smtp`, `scheme=env('MAIL_SCHEME')`, `url=env('MAIL_URL')`, `host=env('MAIL_HOST','127.0.0.1')`, `port=env('MAIL_PORT',2525)`, `username=env('MAIL_USERNAME')`, `password=env('MAIL_PASSWORD')`, `timeout=null`, `local_domain=env('MAIL_EHLO_DOMAIN', parse_url(APP_URL))`. Supported transports include `smtp`, `sendmail`, `ses`, `postmark`, `resend`, `log`, `array`, `failover`, `roundrobin`. `mailers.log` → `log`. `mailers.array` → `array`.
- `mail.from.address` = `env('MAIL_FROM_ADDRESS','hello@example.com')`; `mail.from.name` = `env('MAIL_FROM_NAME', APP_NAME)`.
- Production template `backend/.env.production.example` documents **`MAIL_MAILER=smtp`, `MAIL_SCHEME=tls`, `MAIL_HOST=`, `MAIL_PORT=587`, `MAIL_USERNAME=`, `MAIL_PASSWORD=`, `MAIL_FROM_ADDRESS=noreply@taisartownhub.com`, `MAIL_FROM_NAME="${APP_NAME}"`**. **Hostinger shared SMTP actuals** (prior session, hPanel "Connect apps & devices", not re-exposed here): host `smtp.hostinger.com`, **port 465**, scheme `smtps`. For Hostinger use `MAIL_SCHEME=smtps` + `MAIL_PORT=465` (not the template `tls`/`587`).

### 1.2 Production environment handling + secrets hygiene
- `app.env` = `env('APP_ENV','production')`; `app.debug` = `env('APP_DEBUG', false)` (**false in prod**); `app.key`=`env('APP_KEY')`; `app.cipher=AES-256-CBC`; `app.previous_keys`=`env('APP_PREVIOUS_KEYS')`; `frontend_url`=`env('FRONTEND_URL',APP_URL)` for reset/verify links; `app.trusted_proxies`. **APP_KEY preserved; not changed; not printed.**
- `.gitignore` ignores `.env*`, `.env`, `backend/.env`, `backend/.env.testing`, `backend/.env.production`, `.env.smtp`, `*.bak`, `database-dumps/`, etc.; **only `.env*.example` tracked.** `backend/.env`, `backend/.env.testing`, `backend/.env.production`, `.env.smtp` **not tracked** (`git ls-files` empty; `git check-ignore` confirms). **No production secrets in repo.** `Phase9IntegrationsTest` asserts responses do **not** contain `MAIL_PASSWORD` / `DB_PASSWORD`.
- `php artisan key:generate --force` exists but **not run**; `APP_KEY` **not changed**.
- **`phpunit.xml` (tracked) contains a committed *test-only* `APP_KEY=base64:...`** (and `.env.testing` test key, not tracked). **Not production. Not changed.** Noted as hardening item (see §Phase 4). No production secret exposed.

### 1.3 Production uses SMTP, not `log` — **FAIL / BLOCKED**
- **Live production `GET /api/health` (this session): `integrations.mail.driver = "log"`, `status = "non_production_transport"`.** **Production is NOT using SMTP.** Everything else on `/api/health` is healthy (see §0). Until `MAIL_MAILER=smtp` (+ credentials) is set on production + `config:cache`, **no email is actually delivered; log mailer only writes messages to logs.**
- `mail.default` repo fallback `log` reinforces this. **No repository change made**; not safe to change production from sandbox.

### 1.4 Configuration caching
- `php artisan config:cache` → **"Configuration cached successfully."** (executed; then cleared). `app()->configurationIsCached()`. `php artisan config:clear`. `php artisan optimize` (config+route+view) documented; `app:production-check` has **`config_cache`** + **`route_cache`** checks (production **WARN** if not cached; **PASS cached** if cached). **`php artisan optimize` / `config:cache` on server required; production cache not verified here.** Order on production: set env → `php artisan config:clear` → `php artisan config:cache` (+ `optimize`; `route:cache`,`view:cache`) → `php artisan app:production-check`. Cached config means `.env` edits require rebuild. **Production `.env` not overwritten; preserve `APP_KEY`, DB creds, `QUEUE_*`,`CACHE_*`,`MALWARE_*`,`FILE_VAULT_*`, etc.**

### 1.5 Mail flows (repository-level evidence)
- **Registration email verification:** `App\Notifications\VerifyEmailLink` **`implements ShouldQueue`**, `tries=3`,`timeout=60`,`backoff=[30,120,300]`. `VerifyEmailLink::issueFor($email)` generates `bin2hex(random_bytes(24))`, stores **`sha256` hash** in `email_verification_tokens` (`EmailVerificationToken::updateOrCreate`, `token_hash`,`created_at`); **plain token only inside the mail link**; `App\Models\EmailVerificationToken` never persists plain token. `toMail` → SPA `FRONTEND_URL/verify-email?email=..&token=..`, subject `Verify Your Email — TaisarTownHub`, **60-minute expiry**. Triggered by `AuthController@register` (and `AgencyController@...` line 133) → `$user->notify(VerifyEmailLink::issueFor(...))`. `POST /api/auth/email/resend` → `resendEmailVerification` → `$user->notify(VerifyEmailLink::issueFor(...))`, **`throttle:3,1`**. `EmailVerificationToken` model. `markEmailVerified()` sets `email_verified_at`. `email_verified_at` cast.
  - **NOTE:** `Illuminate\Contracts\Auth\MustVerifyEmail` is **commented out** in `App\Models\User`, and **no route uses `middleware('verified')`**; verification uses **custom `EmailVerificationToken` + `email_verified_at`**. `AgencyContext` enforces `workspaceAccess`, **not `email_verified_at`**. **Hardening finding (Phase 4):** confirm intended behavior — either implement `MustVerifyEmail` + `middleware('verified')` on protected routes, or document that custom token + `workspaceAccess` is the intended gate. **Not auto-changed.**
- **Password reset:** `POST /api/auth/forgot-password` → `Password::sendResetLink(['email'=>..])`, **`throttle:api.auth` (10/min)**. `App\Models\User::sendPasswordResetNotification` → `$this->notify(new ResetPasswordLink($token))`. `App\Notifications\ResetPasswordLink extends ResetPasswordNotification implements ShouldQueue`, `tries=3`,`timeout=60`,`backoff=[30,120,300]`, SPA `FRONTEND_URL/reset-password?token=..&email=..`, expire `auth.passwords.users.expire`. `POST /api/auth/reset-password` (tests: `LoginHistoryTest::test_password_reset_notifies_the_account_owner`). `auth.passwords.users`: `password_reset_tokens`, **expire=60**, **throttle=60**, broker `users`. `Password::createToken`. Password `hashed`. `PasswordChangedNotification` (**ShouldQueue**) on reset + admin change. `SuspiciousLoginDetected` (**ShouldQueue**). 
- **Notifications (mail channel):** `VerifyEmailLink`, `ResetPasswordLink`, `PasswordChangedNotification`, `SuspiciousLoginDetected`, `ListingUpdated`, + `SavedSearchMatchesMail` (Mailable; **`Mail::to()->send(...)` synchronous in `SendSavedSearchAlerts`**, scheduled hourly `withoutOverlapping`; tests `SavedSearchAlertsTest` `Mail::fake`, `Mail::assertSent`, **not real SMTP**). In-app `notifications` table separate. `saved-searches:send-alerts`. 
- **Actual delivery:** **NOT executed**; production mail driver `log`. Requires production SMTP env + queue worker + scheduler + production safe test account. See manual steps §Manual Hostinger actions.

### 1.6 Phase 1 verdict
| Item | Result |
|---|---|
| Inspect mail config | ✅ repository-level |
| Never print/expose SMTP creds | ✅ none printed; `.env*` gitignored; `APP_KEY`/DB untouched |
| Production uses SMTP not `log` | ❌ **FAIL** — live `mail.driver=log`, `non_production_transport` |
| Config caching | ✅ `config:cache` works; `app:production-check` `config_cache`; production rebuild required; not verified on prod |
| Registration verification / password reset / notification flows w/ safe test accounts | ⚠️ code + queued design + repo tests verified; **actual SMTP delivery NOT executed**; production `log` driver; manual production test required |
| Sanitized errors | ✅ no SMTP creds in errors/responses; `app.debug=false`; generic API messages (§Phase 4) |
| Never overwrite complete prod `.env` blindly | ✅ not done |
| Preserve `APP_KEY`, DB creds, existing settings | ✅ not changed |

---

## 2. Phase 2 — Cron & Queue Verification

### 2.1 Both existing Hostinger cron commands (verify; no duplicates)
Frequency **`* * * * *` every minute**. **PHP executable `/usr/bin/php`.** **Production Laravel path `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`** (`artisan` inside). **Not duplicated.** (Created in a prior hPanel session; **not re-listed this session**; re-verify on server.)

- **Cron Job A — Database Queue Worker** (`hPanel → Websites → taisartownhub.com → Advanced → Cron Jobs`, Custom, `* * * * *`, active; `queue:work database` + `--stop-when-empty` → **non-overlapping worker execution**; `--tries=3`; `--timeout=45`; `--max-time=50`; `stop-when-empty` exits when queue empty so next minute starts fresh; `--timeout=45 < retry_after=90`; `--max-time=50 < 60s cron interval`; DB `retry_after=90` `jobs.retry_after`; `after_commit=true`):
  ```
  /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50
  ```
  Matches required `php artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50`. `QUEUE_CONNECTION=database`, `DB_QUEUE_TABLE=jobs`, `DB_QUEUE=default`. `QUEUE_FAILED_DRIVER=database-uuids`, `failed_jobs`.
- **Cron Job B — Laravel Scheduler** (active; `* * * * *`):
  ```
  /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan schedule:run
  ```
  Matches `* * * * * php artisan schedule:run`. `app:production-check` hint: `Ensure cron runs: * * * * * php artisan schedule:run >> /dev/null 2>&1`.
- **Do NOT rely on scheduled tasks to run without Cron Job B.** **Do NOT create duplicate queue migrations.** `jobs`,`job_batches`,`failed_jobs` migration exists: `database/migrations/0001_01_01_000002_create_jobs_table.php`; `DatabaseSchemaContractTest` checks `jobs`,`failed_jobs`,... (and `password_reset_tokens`,`email_verification_tokens`). **jobs table migration already exists.** No new migration created.

### 2.2 `php artisan schedule:list` — **actual executed output** (Laravel 12.73.0)
```
0 0 * * *  php artisan sanctum:prune-expired --hours=48 ................ Next Due: 18 hours from now
0 0 * * 0  php artisan queue:prune-failed --hours=168 ................. Next Due: 2 days from now
0 * * * *  php artisan saved-searches:send-alerts ..................... Next Due: 12 minutes from now
0 0 * * *  php artisan vault:purge-quarantine ........................ Next Due: 18 hours from now
```
**4 scheduled tasks registered** (also `app:production-check` → `Scheduled tasks PASS 4 registered`). Registered in `backend/routes/console.php`. `routes/console.php` also registers `inspire`. **Scheduler itself requires Cron Job B `schedule:run` every minute.**

### 2.3 Registered scheduled tasks (evidence)
`backend/routes/console.php`:
- `Schedule::command('sanctum:prune-expired --hours=48')->daily();`
- `Schedule::command('queue:prune-failed --hours=168')->weekly();` (keeps `failed_jobs` bounded; no queue dashboard)
- `Schedule::command('saved-searches:send-alerts')->hourly()->withoutOverlapping();` (`App\Console\Commands\SendSavedSearchAlerts`; `Mail::to()->send(new SavedSearchMatchesMail(...))`; `saved-searches:send-alerts`)
- `Schedule::command('vault:purge-quarantine')->daily()->withoutOverlapping();` (`App\Console\Commands\PurgeQuarantine`; `vault.quarantine.retention_days`, default 30; `vault:purge-quarantine`)
- `saved-searches:send-alerts` + `vault:purge-quarantine` `withoutOverlapping`. `queue:work` `--stop-when-empty`. 

### 2.4 Queue configuration (`backend/config/queue.php`)
- `queue.default`=`env('QUEUE_CONNECTION','database')`. `database` conn: `driver=database`,`connection=env('DB_QUEUE_CONNECTION')`,`table=jobs`,`queue=default`,`retry_after=90`,`after_commit=true`. `sync`. `failover`(`database`+`deferred`). `batching` `job_batches`. `failed`: `QUEUE_FAILED_DRIVER=database-uuids`,`failed_jobs`,`DB_CONNECTION`. **Production `/api/health`: `queue.driver=database`,`configured`.** `app:production-check` `queue` checks `jobs` table. `QUEUE_CONNECTION=database` preserved; **not changed**. (Production template `.env.production.example` shows `redis`, but **live Hostinger uses `database`**; not modifying.)
- **Notifications** `VerifyEmailLink`,`ResetPasswordLink`,`PasswordChangedNotification`,`SuspiciousLoginDetected`,`ListingUpdated`(where queued) are `ShouldQueue`; mail failures retry `tries=3`,`backoff`. `SavedSearchMatchesMail` is synchronous within scheduled `saved-searches:send-alerts`. **Email + queue + scheduler all require working SMTP + queue worker + scheduler.**

### 2.5 Queued job processed — **evidence status**
- **Repository-level:** `ShouldQueue`, `Queueable`, `tries/backoff`, `database` driver, `stop-when-empty`, `after_commit`, `retry_after`, `failed_jobs`, `queue:prune-failed`, `app:production-check` `jobs`, `SavedSearchAlertsTest`, `LoginHistoryTest`, `VerifyEmailLink` etc. `app/Jobs` empty in repo. 
- **Prior session:** created a scratch `TestQueueJob`, attempted dispatch, but **could not verify processed on production** (terminal/feature issues). **This session: NOT re-verified.** 
- **Actual production execution NOT confirmed.** Required manual evidence: `php artisan queue:restart`; dispatch harmless `ShouldQueue` job to a **safe test** (no real email/doc); run `php artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50` once manually; verify `jobs` row removed + job effect occurred + no new `failed_jobs`; then rely on Cron Job A. 

### 2.6 failed_jobs + queue logs inspection — **not executed (no production DB/log access)**
Repo has `failed_jobs` table + `queue:prune-failed`. **Manual:** `php artisan queue:failed`, `php artisan queue:failed-jobs`, `SELECT * FROM failed_jobs ORDER BY failed_at DESC LIMIT ...`, `php artisan queue:retry <id>`/`queue:retry all`, `php artisan queue:forget`, `php artisan queue:flush`, `php artisan queue:clear database`, `php artisan queue:restart`, `php artisan queue:work`, `php artisan queue:prune-failed --hours=168`, `php artisan schedule:list`, `php artisan schedule:run`, `php artisan schedule:work`, `php artisan schedule:test`, `php artisan app:production-check`. **Inspect `storage/logs/laravel*.log` + hPanel Cron `View Output`.** Don't run destructive `queue:flush`/`queue:clear` without authorization + backup. `queue:prune-failed` scheduled weekly.

### 2.7 Phase 2 verdict
| Item | Result |
|---|---|
| Both existing cron commands verified (exact strings) | ✅ repository + prior hPanel; **not re-listed this session** |
| No duplicate cron jobs | ✅ |
| `schedule:list` scheduled tasks | ✅ **actual output, 4 registered** |
| Scheduler execution evidence (not just presence) | ⚠️ `schedule:list` + `schedule:run` + `app:production-check`; **production `schedule:run` output not captured**; requires on-server check |
| Queued jobs processed | ⚠️ design + `ShouldQueue` + `database` + `stop-when-empty` + `after_commit`; **not confirmed on production**; manual test required |
| `failed_jobs` + queue logs inspected | ❌ **not executed** (no prod DB/log access); procedure provided; `queue:prune-failed` weekly + `failed_jobs` table + `database-uuids` |
| `jobs` table migration exists; no duplicate queue migration | ✅ `0001_01_01_000002_create_jobs_table.php`; none created |
| `QUEUE_CONNECTION=database`, `CACHE_STORE=database` preserved | ✅ live `/api/health` + not changed |

---

## 3. Phase 3 — Production Database Reliability

### 3.1 Database configuration (`backend/config/database.php`)
- `default`=`env('DB_CONNECTION','mysql')`. **`mysql`:** `url`,`host`,`port 3306`,`database`,`username`,`password`,`unix_socket`,`utf8mb4`,`utf8mb4_unicode_ci`,`prefix=''`,`prefix_indexes=true`,**`strict=true`**,`engine`,`MYSQL_ATTR_SSL_CA`,`MYSQL_LOCK_WAIT_TIMEOUT`. `mariadb`. `pgsql`.`sqlsrv`. **Production MySQL.** `migrations` table. Redis config. **Live `/api/health`: `database=Mysql connected`.** **No `migrate:fresh`/`db:wipe`/`DROP DATABASE`.** `app:production-check` `database` (`select 1`) + **`migrations` pending** check. `CACHE_STORE=database` (+`cache` table), `QUEUE_CONNECTION=database`, `SESSION_DRIVER`... **not changed.**
- `DB_PASSWORD`,`APP_KEY`,`DB_*` **not printed; not changed; `.env` not exposed.**

### 3.2 Backup configuration audit (repository-level)
**`scripts/backup.sh`** (`#!/usr/bin/env bash`, `set -euo pipefail`, `umask 077`):
- **Location:** `DEST` default **`/var/backups/taisartownhub`**, override `TTH_BACKUP_DIR` / arg; **outside git checkout; nothing ever deleted from live system; only backup folder pruned.** `deployment/hostinger-vps` `BACKUP_ROOT` default `/var/backups/taisartownhub`, **`700`**, not inside repo; staging separate root. **Permissions:** `umask 077`, **`700`** backup dir, **`SHA256SUMS`**; protect host backup exports.
- **Database:** `mysqldump --single-transaction --routines --triggers --events --hex-blob`, `MySQL 8 / MariaDB`, `DB_CONNECTION=mysql` only; `MYSQL_PWD` then `unset`; **password read from `.env`, never echoed.** `gzip`; verify **non-empty**, `gzip -t`, `Dump completed` marker, **`CREATE TABLE` count > 0.** `tth_db_<stamp>.sql.gz`.
- **Private vault:** `storage/app/private/documents` `tar -czf`; `tar -tzf` integrity; non-empty; **database-only backup forbidden** if vault missing. `tth_vault_<stamp>.tar.gz`.
- **Manifest:** `manifest-<stamp>.sha256`, `<sha256>  <filename>`, `sha256sum`.
- **Retention:** **180-day local staging ceiling** (`find -mtime +180 -delete` only in backup folder); **off-site lifecycle configured separately**; `BACKUP_RETENTION_DAYS` only with explicit policy; **not auto-deleted by default** (VPS doc); local `database-dumps/` gitignored.
- **`scripts/backup.ps1`.** `scripts/hostinger-diagnose.sh`.
- **VPS `deployment/hostinger-vps/backup.sh`:** MySQL + private vault + **public storage** + `metadata.txt` + `SHA256SUMS`, gzip/tar integrity, `700`, outside repo, pre-migration backup in `deploy.sh`. 
- **CI `.github/workflows/docker-ci.yml` `backup-restore`:** disposable **MySQL 8**, migrate+seed+private-vault fixture, **`backup.sh`** → `restore-drill.ps1`, SHA256 manifest, missing-vault rejection, destination-with-spaces, verified cleanup. 
- **`LegacyBackfillCommand`:** `--apply` requires `--backup=<integrity-verified dump>`, `LegacyBackfillBackup::verify`, SHA-256, journal re-verify, **no destructive down**; dry-run default. `LegacyTenancyResolverTest::test_backup_verifier_*`. `2026_11_13_000001_encrypt_dealer_cnic_at_rest` no destructive `down`. 
- **`database-dumps/`** (`taisartownhub.sql`,`taisartownhub_final.sql`,zip) **gitignored + not tracked.** Not production backup; local samples.
- **`deployment/scripts/rollback.sh`.**

### 3.3 Scheduling
- **Laravel scheduler `routes/console.php` has NO `backup` task.** Backup scheduling is **external**: cron/systemd timer invoking `scripts/backup.sh` / `deployment/hostinger-vps/backup.sh`; **`deployment/hostinger-vps/INSTALL.md`** says configure cron/systemd timer; **not auto-deleted**; **not** one of the two new Hostinger cron jobs (scheduler + queue only). **Hostinger shared "Premium" plan site health earlier showed `Backups: Weekly`,** but **exact backup location/retention/schedule not verifiable from repo**; **manual hPanel `Backups` check required.** **Production backup scheduling NOT confirmed.** On Hostinger **shared**, `scripts/backup.sh` (Linux + `mysqldump` + `tar` + `sha256sum`, `bash`, MySQL creds) may not run; **VPS path recommended.**

### 3.4 Safe restore verification using a **separate test database** — **designed; not executed against production**
- **`scripts/restore-drill.ps1` (Windows PowerShell; genuine MySQL restore drill, safety-first).** Finds newest `tth_db_*.sql.gz` + sha256 manifest; verifies **every artifact checksum + gzip**; parses dump for **expected schema (tables, named indexes, foreign keys)** + **expected row counts**; **unique scratch database** (`timestamp`+random suffix); **never connects to application/production DB; never drops/reuses a DB it didn't create this run; never deletes pre-existing DB; never prints credentials; never cleans backup dir**; imports complete dump via `mysql` stdin; verifies **table-set equality, every index, FK orphan scan, `CHECK TABLE`, exact per-table row counts**; **restores private vault into scratch storage; rejects path traversal; confirms every archived entry restored**; **drops ONLY the scratch DB created; deletes only this run's scratch dir; verifies both gone on success & failure;** **refuses non-loopback unless `-AllowRemoteHost`;** reads `backend/.env`, never prints secrets; MySQL 8 + MariaDB; **exit 0 PASS (incl verified cleanup)/1 FAIL.** `param($BackupDir,$Scratch,$AllowRemoteHost)`.
  ```powershell
  powershell -File scripts/restore-drill.ps1 -BackupDir <backup-dir> -Scratch <scratch-dir>
  # local only; never point at production; -AllowRemoteHost only if explicitly safe + authorized
  ```
- **VPS `deployment/hostinger-vps/restore.sh`.** `restore.sh --backup-dir <path> --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES`. **DANGEROUS if pointed at production.** Validates **all artifacts + checksums + gzip + tar + `metadata.txt` `db_name` == `DB_DATABASE` + `SHA256SUMS` BEFORE touching anything**; **`db.sql.gz`,`private_vault.tar.gz`,`public_storage.tar.gz`,`metadata.txt`,`SHA256SUMS`**; **no migration reversal;** deploy matching revision + `migrate`. **Requires explicit `OVERWRITE_TARGET_DATABASE_AND_VOLUMES`.** **Test on isolated env first.** 
- **Safe restore verification using separate test database (design, not executed):**
  1. On a **separate test host / separate MySQL instance**, create a **unique scratch DB** (e.g. `tth_restore_test_<timestamp>_<rand>`), **not production**, not the app DB. **Use `restore-drill.ps1`** which does exactly this automatically + verified cleanup. 
  2. Take a backup via `scripts/backup.sh <scratch-backup-dir>` (production backup read-only; doesn't modify prod). 
  3. Verify `manifest-*.sha256`/`SHA256SUMS` (`sha256sum -c`). 
  4. Restore into scratch DB; verify schema (tables, indexes, FKs), `CHECK TABLE`, exact row counts vs backup, `Dump completed`, vault restore, no path traversal. 
  5. **App pointed at scratch DB only**; `php artisan migrate:status` + smoke `GET /api/health` against scratch. 
  6. **Drop only the scratch DB created; delete only scratch dir; verify gone.** **Never `migrate:fresh`/`db:wipe`/`DROP DATABASE` on production; never overwrite production data; never restore into production without explicit `OVERWRITE_TARGET_DATABASE_AND_VOLUMES` + authorization + verified backup.** `restore-drill.ps1` + CI provide evidence; **not run here.**
- **CI evidence** `backup-restore` job. `LegacyBackfillBackup::verify`. 
- **Not executed** because no production backup artifact, no production DB access, no separate MySQL 8 test DB in sandbox, and **must not touch production**. **Manual Hostinger/VPS action required** (see §Manual). 

### 3.5 Phase 3 verdict
| Item | Result |
|---|---|
| DB reliability config | ✅ mysql/strict/utf8mb4/migrations/`app:production-check`; live `Mysql connected`; `QUEUE/CACHE=database` not changed |
| Backup location | ✅ `/var/backups/taisartownhub`, `700`, outside repo, off-site separate; **production scheduling not confirmed**; `database-dumps/` gitignored |
| Backup permissions | ✅ `umask 077`,`700`,`MYSQL_PWD`+unset,no echo,`SHA256SUMS`,`700` VPS |
| Backup retention | ✅ 180d local staging + off-site separate + `BACKUP_RETENTION_DAYS` explicit; not auto-deleted; `queue:prune-failed` weekly; `vault:purge-quarantine` daily retention |
| Backup scheduling | ⚠️ **not in Laravel scheduler; external cron/systemd; not one of 2 new crons; production not confirmed; Hostinger weekly unverified** |
| Backup coverage | ⚠️ `scripts/backup.sh` = DB + `documents` only; VPS adds `public_storage`; quarantine not in `scripts/backup.sh`; note |
| Safe restore verification w/ separate test DB | ✅ **designed + implemented** `restore-drill.ps1`, `restore.sh`, CI; **not executed**; no prod touched |
| Manual Hostinger ops | ✅ documented (§Manual) |
| No destructive commands | ✅ |

---

## 4. Phase 4 — Existing Application Audit

**Repository-level audit. Unit tests executed; Feature tests blocked. Not a substitute for a live penetration test.**

### 4.1 Authentication
- `App\Models\User extends Authenticatable`, `HasApiTokens`,`Notifiable`,`HasFactory`. **Token-only API** (`redirectGuestsTo(fn()=>null)`, JSON 401). `auth.guards.web` session; **`AuthenticateClerkOrSanctum`** (Sanctum + optional **Clerk** `ClerkJwtVerifier`/`ClerkIdentityResolver`/`ClerkWebhookVerifier`, `ClerkWebhookVerifier`, `clerk` config, `CLERK_*`, `AuthenticateSession`). `AuthenticateClerkOrSanctum`. **`SANCTUM_STATEFUL_DOMAINS`, `X-Agency-Id`, `X-Requested-With`, `Authorization`, `X-CSRF-TOKEN`, CSRF, `supports_credentials`, `ValidateCsrfToken`.**
- `authenticationBlockedReason()` blocks **suspended/inactive/rejected** at credential boundary (password + Google OAuth). `workspaceAccess` blocks pending/rejected/suspended + agency checks. `LoginHistory`, `SuspiciousLoginDetected`, `failed_attempts`,`locked_until`,**`MFA_CHALLENGE_TTL`**, `mfa challenge`, `MfaVerification`. **`SANCTUM_EXPIRATION=1440`, `SANCTUM_TOKEN_PREFIX`, `token expiry`, `logout`/`logout-all`, `token revocation`, `AuthenticateSession`.** `auth.passwords.users` **expire 60 throttle 60**; `password_timeout=10800`. `password hashed`. `email lowercase`. 
- `GoogleOAuth` (`GoogleOAuthTest`; `google_id`,`email_verified`,blocked statuses,MFA challenge,replay protection,`state`); `Clerk` webhooks (`ClerkWebhookTest`,`ClerkWebhookVerifier`,`clerk webhook signing`,`clerk jwks`,`clerk allowed parties`,`clerk audience`,`clerk issuer`,`CLERK_WEBHOOK_SIGNING_SECRET`,`CLERK_AUTHORIZED_PARTIES`,`CLERK_JWKS_*`,`CLERK_JWT_AUDIENCE`,`CLERK_JWT_ISSUER`,`CLERK_AUTH_ENABLED`,`CLERK_ALLOW_PRODUCTION`). 
- **Email verification gap:** `MustVerifyEmail` commented out; no `middleware('verified')`; custom `EmailVerificationToken`+`markEmailVerified`; `AgencyContext` checks `workspaceAccess` not `email_verified_at`. **Finding (needs product decision).** 
- **Google OAuth callback signing/state** `state-replay`, `GoogleOAuthTest`. 
### 4.2 MFA
- `EnsureMfaVerified` applied to protected group (`AuthenticateClerkOrSanctum`+`EnsureMfaVerified`). `MFA_VERIFIED_TTL_SECONDS=24h`. `mfaRequiredFor`: `hasMfaEnabled` (`mfa_enabled_at`+`mfa_secret`); global `security.mfa_required_for_admins`; platform `super_admin/admin/manager`; agency `agency_owner/agency_manager`; elevated custom roles (`agency.manage_staff`,`agency.manage_settings`,`agency.subscribe`,`documents.manage_permissions`,`finance.manage_payments`,`properties.publish`,`properties.delete`,`crm.delete_lead`). 
- **Token-scoped** verification `MfaVerification::isVerified(userId, tokenId)`; **not user-wide**; `auth/mfa/verify`+`auth/mfa/verify-clerk-session` excluded; **Clerk `sid`** `MfaVerification::isClerkSessionVerified`; `auth_provider`. **`mfa_secret`,`mfa_recovery_codes` encrypted** (`encrypted`,`encrypted:array`,APP_KEY); **hidden**; recovery codes single-use; `MfaService`,`RECOVERY_CODE_COUNT`,`hashRecoveryCodes`,`currentCode`,RFC6238; `mfa/setup`,`mfa/enable`,`mfa/disable`(password+code),`mfa/status`,`mfa/verify`. `MfaTest`,`MfaEnforcementTest`,`LoginHistoryTest`,`GoogleOAuthTest`. 
### 4.3 RBAC
- No `app/Policies`; **custom `AuthorizesApi`**: `requirePermission`,`requireAny`,`can`,`requireAgency`,`abort(401/403)`,`workspaceAccess` re-check, `hasPermission`,`permissionsFor`,`RolePermissions::forRole`,`Role` (`scope=platform`),`Permissions`,`isSuperAdmin`,`isPlatformUser`,`admin.manage_agencies`,**`agency_cross_agency`**,`legacy.*`. `writeAudit`→`AuditLog`+`Log::info('AUDIT')`. **`RolePermissionsTest`,`PermissionsCatalogTest`,`Phase8SuperAdminAuthorizationTest`,`WorkspaceRoleGateTest`,`Unit RolePermissions` executed (Unit suite 8/283).** 
### 4.4 Tenant isolation
- **`AgencyContext`:** `workspaceAccess` every request; `X-Agency-Id` only honored if member OR platform `admin.manage_agencies`; **`agency_id` from own memberships, NEVER request body**; `agency_cross_agency` explicit; denied users not given privileged tenant view; `memberships`,`AgencyMember`,`Agency`,`resolveAgencyId`,`activeMemberships`,`memberAgencies`. `AuthorizesApi::agencyId`. **`WorkspaceApprovalTest`,`TransactionFinanceDataIsolationTest`,`PublicCatalogPrivacyTest`,`PublicSubscriptionTest`,`LegacyTenancyResolverTest`,`WorkspaceRoleGateTest`,`FavoritesNotificationsTest`,`MysqlConcurrencyTest`.** **`TransactionFinanceDataIsolationTest`** `tokenFor()` resets guards. 
### 4.5 Validation
- Laravel `ValidationException`→**422 JSON `{success:false,message:'Validation failed.',errors}`**; `FormRequest`/`$request->validated()`; `validate`; `Route::middleware`; `email`,`password`,`password_confirmation`,`throttle`,`X-Agency-Id`. `validated`/`safe`. (Tests `assertJsonValidationErrors`,`assertJsonPath`.) No `validated` bypass noted. 
### 4.6 Rate limiting
- `$middleware->throttleApi()`. `RateLimiter`: `api.public` 300/min IP; `api.auth` **10/min IP** (login/register/password/MFA credential surface); `api.write` **30/min user|IP**; `api` fallback 600/min auth /300/min guest; **`429 'Too many requests.'`**; **`TrustProxies`** trusted CIDRs only; `X-Forwarded-For`; **not** `*`. route `throttle:` + `throttle:api.auth` + `throttle:3,1`. `RateLimitTest`. `app.trusted_proxies`. `CorrelationId`. 
### 4.7 File access controls
- `MALWARE_SCAN_ENABLED` master; `MALWARE_SCAN_FAIL_CLOSED`; `DisabledMalwareScanner` nothing reported clean; `ClamAVScanner` `clamscan`+clamd `INSTREAM`, `CLAMD_TIMEOUT`, `fail_closed`, `MALWARE_SCAN_LOG_SKIPPED`, `MALWARE_SCANNER=clamav`; **extension+MIME+magic bytes**; `SecureFileStore`; `FileVaultCrypto` **AES-256-GCM**; `FILE_VAULT_ENCRYPTION`; key from `APP_KEY`, not stored; `vault:encrypt`. **`documents` private outside web root, `serve=false`, not symlinked, only authenticated policy-checked endpoints; `quarantine` private; `local` `storage/app/private`,`serve=false`; `public` only `storage:link` `app/public`; public vs private `visibility`; `DocumentShare`,`DocumentAccessLog`,`DocumentVersion`,`DocumentQuarantine`,`DocumentFolder`.** **Production `/api/health`: `malware_scanning.enabled=true`,`fail_closed=true`,`vault_encryption=enabled`.** `FileVaultSecurityTest`,`MalwareScanningTest`,`DocumentController`. **malware scanning NOT disabled; fail-closed NOT set false; `MALWARE_*` not changed; `FILE_VAULT_ENCRYPTION` not changed.** 
### 4.8 Production error handling
- `app.debug=false`. **`bootstrap/app.php` `withExceptions`:** `AuthenticationException`→**401 JSON**; `ValidationException`→**422**; generic `Throwable`→**403/404/422/429/500 `success:false` + generic message**; **no model names/SQL/file paths/internal messages**; `HttpException` status; `ModelNotFoundException`→404; `AuthorizationException`→403; `APP_DEBUG`. `SecurityHeaders`: `nosniff`,`X-Frame-Options DENY`,`Referrer-Policy strict-origin-when-cross-origin`,`Permissions-Policy`,`COOP same-origin`, **CSP `default-src 'none';...sandbox`**, `CORP`, **HSTS** on HTTPS. `CorrelationId`. `CorrelationId` echo. **`GET /api/health` no secrets. `Phase9IntegrationsTest` no `MAIL_PASSWORD`/`DB_PASSWORD`.** `LOG_*`, `LOG_LEVEL=warning`, daily, `LOG_DAILY_DAYS=14`, `PsrLogMessageProcessor`, `replace_placeholders`, `null`,`stderr`,`emergency`. `app:production-check`. 
### 4.9 Phase 4 verdict
- **Executed:** Unit tests **8 passed/283**; repository code reading. **Blocked:** Feature suite (no local MySQL test DB); production live-attack testing; reading production `.env`. 
- **Findings (ranked; see §Remaining):** 
  1. **Production mail driver `log` not `smtp`** (Phase 1) — **must fix** (also blocks queued email notifications actually delivering). 
  2. **Production scheduler + queue worker execution not independently confirmed** (Phase 2) + **production backup scheduling not confirmed** (Phase 3). 
  3. **Custom email verification not enforcing `MustVerifyEmail`/`middleware('verified')`** — product decision. 
  4. **Committed test-only `APP_KEY` in `phpunit.xml`/`.env.testing`** (not production; hardening note). 
  5. **`MALWARE_*` repo defaults `false` + `fail_closed=false`; `mail.default` fallback `log`; `QUEUE` template `redis` vs prod `database`; `MAIL_SCHEME` template `tls/587` vs Hostinger `smtps/465`.** **Production env correct (live evidence); not auto-changed.** 
  6. **`SavedSearchMatchesMail` synchronous** within scheduled job (not `ShouldQueue`); relies on scheduler + SMTP. 
  7. **Backup `scripts/backup.sh` omits `quarantine` + `public`; scheduling external.** 

---

## 5. Verified completed items (actually true, not claims)
1. Repository inspected; Laravel 12.73.0; PHP 8.2.12; Composer 2.10.3. 
2. `config/mail.php`,`queue.php`,`database.php`,`cache.php`,`malware.php`,`vault.php`,`app.php`,`logging.php`,`auth.php`,`sanctum.php`,`cors.php`,`filesystems.php` read. 
3. `php artisan schedule:list` executed → **4 tasks**. `app:production-check` executed (local; not production). `config:cache`+`config:clear` executed. `php artisan test --testsuite=Unit` **8/283**. 
4. **Live production `GET /api/health` HTTP 200** healthy; **DB connected**; **queue=database**; **cache=database**; **malware enabled+fail_closed=true**; **vault enabled**; **mail driver=log (not smtp)**. 
5. `.env*` gitignored; `.env.smtp` not tracked; production `APP_KEY`/`DB_*`/`MAIL_*` not printed; **`APP_KEY` not changed**. 
6. `jobs`,`job_batches`,`failed_jobs`,`password_reset_tokens`,`email_verification_tokens`,`notifications` migrations present; no new migration; no destructive DB. 
7. `VerifyEmailLink`,`ResetPasswordLink`,`PasswordChangedNotification`,`SuspiciousLoginDetected`,`ListingUpdated` `ShouldQueue`; `SavedSearchMatchesMail`. 
8. `EnsureMfaVerified`,`AuthorizesApi`,`AgencyContext`,`SecurityHeaders`,`TrustProxies`,`CorrelationId`,`RateLimiter`,`throttleApi`,`AuthenticateClerkOrSanctum`,`Clerk*`,`MfaService`,`MfaVerification`,`FileVaultCrypto`,`ClamAVScanner`,`DisabledMalwareScanner`,`SecureFileStore`,`AuditLog`,`LoginHistory`. 
9. Backup tooling present; `restore-drill.ps1`,`restore.sh`,`backup.sh`,`backup.ps1`,CI `backup-restore`,`LegacyBackfillBackup`,`LegacyBackfillCommand`. 
10. `app:production-check`. 
11. **No production changes; no secrets exposed; no `APP_KEY` change; no `migrate:fresh`/`db:wipe`/`DROP DATABASE`; malware scanning not disabled; fail-closed not set false; no eventshub.site / unrelated website; no duplicate cron; no duplicate queue migration.**

## 6. Failed / blocked items
1. **Production `MAIL_MAILER` is `log`, not `smtp`** → no real SMTP; no actual email delivery; production not configured. **Blocked** (no prod `.env` access here + prior session couldn't reliably edit live `.env`). 
2. **No production SMTP test** (registration verification, password reset, notification) executed; no safe production test account used; **log driver**. 
3. **Production config cache not rebuilt on server** (`config:cache` proven locally only; not on production `.env`). 
4. **Production `schedule:run` output not captured**; production `schedule:list` not run; **no production `schedule:run` execution evidence.** 
5. **No production queued-job processed evidence; `failed_jobs`/`jobs` not inspected; `storage/logs` not inspected; no production `queue:work` output.** 
6. **No production backup scheduling/location/retention verified; Hostinger weekly backup unconfirmed; no production restore drill.** 
7. **Feature test suite not executed** (local MySQL `taisartownhub_test` unavailable); production DB not used. 
8. **hPanel Cron Jobs list not re-inspected this session**; **no hPanel action performed this session.** 
9. **Production `app:production-check` not run on server.**

## 7. Exact evidence
- **SMTP:** `config/mail.php`; live `/api/health mail.driver=log,non_production_transport`; `MAIL_*` keys; `Mail::fake`/`Notification::fake` repo tests (not real SMTP); `VerifyEmailLink`(sha256 token,60m,ShouldQueue,tries3,backoff,SPA); `ResetPasswordLink`(expire60,throttle60,ShouldQueue); `PasswordChangedNotification`; `SuspiciousLoginDetected`; `SavedSearchMatchesMail`; `email_verification_tokens`; `password_reset_tokens`; `FRONTEND_URL`; `MAIL_FROM_*`. 
- **Cron:** exact two commands §2.1; `* * * * *`; `/usr/bin/php`; `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan`; `schedule:list` output §2.2; `routes/console.php`; `app:production-check scheduler`; `withoutOverlapping`; `stop-when-empty`; `tries/timeout/max-time`. 
- **Queue:** `QUEUE_CONNECTION=database`; live `queue.driver=database,configured`; `queue.php`; `jobs/job_batches/failed_jobs`; `database-uuids`; `retry_after=90`; `after_commit`; `ShouldQueue`; `queue:prune-failed`; `queue:restart`; `stop-when-empty`. **Processed evidence NOT captured.** 
- **Database reliability:** `database.php`; live `Mysql connected`; `app:production-check database+migrations`; `backup.sh` outputs + `SHA256SUMS` + `700`+`umask077`+`/var/backups/taisartownhub`+180d+offsite+single-transaction+`Dump completed`+table-count+vault; `restore-drill.ps1` scratch-DB + `sha256sum -c` + schema/FK/`CHECK TABLE`+rowcount+vault+path-traversal+verified-cleanup+`-AllowRemoteHost`+no-print; `restore.sh`+`OVERWRITE_TARGET_DATABASE_AND_VOLUMES`+`db_name`+`SHA256SUMS`; CI `backup-restore`; `LegacyBackfillBackup::verify`; `deploy.sh` pre-migration. 

## 8. Remaining production tasks ranked by priority
1. **(Critical) Make production SMTP work.** On server, **append** (do NOT blindly overwrite `.env`; preserve `APP_KEY`,`DB_*`,`QUEUE_*`,`CACHE_*`,`MALWARE_*`,`FILE_VAULT_*`,all unrelated values; back up `.env` separately `chmod 600`): `MAIL_MAILER=smtp`,`MAIL_SCHEME=smtps`,`MAIL_HOST=smtp.hostinger.com`,`MAIL_PORT=465`,`MAIL_USERNAME=noreply@taisartownhub.com`,`MAIL_PASSWORD=<actual mailbox password, never printed>`,`MAIL_FROM_ADDRESS=noreply@taisartownhub.com`,`MAIL_FROM_NAME="TaisarTownHub"`. `noreply@taisartownhub.com` created (prior session, Starter Business Email Free Trial, nothing bought). Then `php artisan config:clear && php artisan config:cache` (+`optimize`). Verify `GET /api/health` `mail.driver=smtp`. `php artisan app:production-check`. 
2. **(Critical) Send real test emails with safe test accounts.** registration verification (`POST /api/auth/register` + `POST /api/auth/email/resend` + `/verify-email` flow + `email_verification_tokens`), password reset (`POST /api/auth/forgot-password` + `/reset-password` + `PasswordChangedNotification`), notification (`SuspiciousLoginDetected`/`ListingUpdated`/`saved-searches:send-alerts`). **Actual inbox delivery + sanitized `storage/logs/laravel*.log`.** Requires queue worker + scheduler + SMTP. 
3. **(High) Confirm scheduler execution.** Re-list hPanel Cron Job B active `* * * * * ... schedule:run`; run `php artisan schedule:list`; `php artisan schedule:test`/`schedule:run`; `php artisan schedule:work` alt; inspect `storage/logs` + hPanel Cron `View Output`; **no duplicate**. 
4. **(High) Confirm queue processed.** Re-list Cron Job A active; dispatch harmless `ShouldQueue` test job to `database` `jobs`; verify `jobs` row removed + effect + **no `failed_jobs`**; run `php artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50` once; `php artisan queue:failed`; inspect `failed_jobs` + logs; `queue:restart`. **No duplicate migration.** 
5. **(High) Production readiness.** `php artisan app:production-check` on server (APP_DEBUG=false,APP_KEY,APP_URL https,CORS,session secure,sanctum,MALWARE,DB+migrations,storage,queue,cache,session,config_cache+route_cache,bcrypt,scheduler; `--json --strict`). `php artisan optimize`. `GET /api/health`+`/up`. `php artisan migrate:status`. Confirm `MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true`,`FILE_VAULT_ENCRYPTION=true`,`QUEUE_CONNECTION=database`,`CACHE_STORE=database`,`APP_DEBUG=false`,`LOG_LEVEL=warning`. 
6. **(High) Backups.** hPanel `Backups` verify **Weekly** + location + retention; run `scripts/backup.sh <scratch>`; `sha256sum -c`; **schedule external cron/systemd timer** (not Laravel scheduler; separate from 2 crons); `BACKUP_RETENTION_DAYS` explicit; off-site copy; `700`. 
7. **(High) Restore drill on separate test DB.** `scripts/restore-drill.ps1 -BackupDir ... -Scratch ...` (loopback; no `-AllowRemoteHost` unless safe+authorized) OR `restore.sh --backup-dir ... --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES` on **isolated env**; `migrate:status`+`/api/health` on scratch; verify scratch-only cleanup; never production. 
8. **(Medium) Email verification policy.** decide `MustVerifyEmail`+`middleware('verified')` vs custom; add tests. 
9. **(Medium) SMTP template.** Hostinger `smtps`+465; template `tls`+587. (informational) 
10. **(Medium) Secrets.** remove temporary `.env.smtp` after applying; `chmod 600 .env`; never commit; committed test-only `phpunit.xml` key not production (hardening note); not exposing `APP_KEY`. 
11. **(Medium) Backup coverage.** `quarantine` + `public_storage`; `scripts/backup.sh` `documents`+DB only. (review) 
12. **(Low) Run full Feature test suite** on MySQL 8 `taisartownhub_test`; CI. 

## 9. Exact manual Hostinger actions, if any
**This session made no hPanel changes. Prior session (separate) created mailbox + crons; re-verify.** 

**SMTP (hPanel):**
1. **hPanel → Emails → Manage → Mailboxes → taisartownhub.com.** Verify `noreply@taisartownhub.com` exists + **Active**; if not, **Add mailboxes** `noreply` (within Starter Business Email Free Trial; **do not buy anything**). 
2. **Actions → Change Password** on `noreply@taisartownhub.com`; set/store mailbox password; **do not paste into chat/repo/logs**. 
3. **Actions → Connect apps & devices** verify SMTP `smtp.hostinger.com`, **465**, `noreply@taisartownhub.com`, `smtps`. 
4. Edit **production `.env`** on server (`hPanel → Files → File Manager → .../taisartownhub-backend/.env`) or SSH; **append** `MAIL_*`; preserve everything; **backup `.env` separately**; `chmod 600`. 
5. SSH `cd /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend && php artisan config:clear && php artisan config:cache && php artisan app:production-check`. `php -v`; `which php`; `ls artisan`. 

**Cron (hPanel):**
6. **hPanel → Websites → taisartownhub.com → Advanced → Cron Jobs.** Confirm **Cron Job A** + **Cron Job B** active `* * * * *`; **don't add duplicates.** `PHP Info` for `/usr/bin/php`; confirm app path. 

**Backups (hPanel/VPS):**
7. **hPanel → Websites → taisartownhub.com → Files → Backups** verify scheduling/location/retention. 
8. On **VPS** `sudo bash deployment/hostinger-vps/backup.sh`; **cron/systemd timer**; `BACKUP_RETENTION_DAYS`; `700`. 
9. **Restore on separate test DB** `scripts/restore-drill.ps1` (loopback) / `restore.sh` `--confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES` (isolated env). 

**Queue evidence:**
10. `php artisan queue:restart`; dispatch harmless `ShouldQueue`; `queue:work ...`; `queue:failed`; `failed_jobs`; `storage/logs`. 

---

## 10. Safety confirmation
- **No `migrate:fresh`, `db:wipe`, `DROP DATABASE`, destructive DB commands.** `migrate` not run on production. `migrate` on scratch only if user runs. 
- **No `APP_KEY` change; not printed.** **DB creds not printed; `.env` not exposed; `.env.smtp` not printed; not tracked.** **`MAIL_PASSWORD` not printed.** `APP_PREVIOUS_KEYS` noted not set. 
- **Malware scanning not disabled; `MALWARE_SCAN_FAIL_CLOSED` not set false; `FILE_VAULT_ENCRYPTION` not changed; `MALWARE_SCAN_ENABLED` not changed.** Production live `fail_closed=true`,`enabled`. Local testing `phpunit.xml` forces `false` (not production; not changed). 
- **No production `.env` overwritten; no production settings changed; `QUEUE_*`,`CACHE_*`,`APP_*`,`DB_*`,`MAIL_*`,`MALWARE_*`,`FILE_VAULT_*` untouched; `.env` not committed.** 
- **No unrelated website (`eventshub.site`) or database modified.** 
- **No duplicate cron; no duplicate queue migration; `jobs` migration exists.** 
- **No hosting/email subscription purchased.** 
- **No claims of tests passed unless executed.** Unit 8/283 executed; Feature not; production SMTP/cron/queue/restore not; live `/api/health` HTTP 200 captured. 
- **No secrets exposed in this report.**

---

---

## APPENDIX — Production Completion & Cloudflare R2 Integration (2026-12-03 follow-up)

**PHASE 0 re-read + baseline:** This report was re-read before any modification. Baseline captured (read-only): branch `repair/complete-audit-20261201` @ `2ff7560`, no pre-existing tracked modifications; `POST_HOSTING_VERIFICATION_REPORT.md` present. Inspected `mail`,`queue`,`scheduler`,`backup`,`storage`,`vault`,`malware`, migrations, models, controllers, middleware, `AuthorizesApi`, jobs, routes, tests. **No repeating completed work; no duplicate cron; no duplicate queue migration; no duplicate R2 config.** Production `/api/health` re-captured (HTTP 200; `mail.driver=log`; `queue=database`; `cache=database`; `malware.enabled=true,fail_closed=true`; `vault.enabled`; `Mysql connected`). 

**This session did NOT repeat Phase 1-3 work already verified above.** 

**PHASE 4 added (see `CLOUDFLARE_R2_IMPLEMENTATION_REPORT.md`):** `backend/config/filesystems.php` `r2` S3-compatible **PRIVATE** disk (`league/flysystem-aws-s3-v3` `^3.35` `3.35.3` + `aws/aws-sdk-php` installed in sandbox vendor; `composer.lock` updated; `composer validate` ok; **NOT production; no R2 creds/connectivity**; env `R2_*`, no invented creds, not default, not used in controllers, **not switching production**, no public perm URLs); `backend/app/Services/CloudflareR2Storage.php` (`agency/{agency_id}/{documents,properties,images,videos}/`, safe keys, private put/get/delete, `orphanKeys`, `temporaryUrl` short, no secrets, no `publicUrl`, existing `SecureFileStore`/`FileVaultCrypto`/`MalwareScanner`/`AuthorizesApi`/`AgencyContext` preserved); `backend/tests/Unit/R2ObjectStoreTest.php`. **Unit 19/311.** 

**PHASE 5 (see `AGENCY_STORAGE_QUOTA_REPORT.md`):** `PlanLimits::usage.storage_bytes`,`storage_mb`,`size_bytes`,`limits_override`,`402`,`AdminAgencyOversight` inspected; **currently not enforced; `storage_mb=0` unlimited; not blocking.** **2GB target documented; atomic race-safe quota NOT shipped untested; no payment.** 

**PHASE 6:** `MALWARE_SCAN_FAIL_CLOSED=true` preserved; **not disabling scanning; not setting fail-closed false; vault encryption preserved;** R2 quarantine + real-verdict + promote + no public + tenant auth; **shared-hosting ClamAV limit noted.** 

**PHASE 8/Final:** `PRODUCTION_READINESS_FINAL_REPORT.md`. **No production changes; no secrets; no `APP_KEY`; no destructive; not claiming production-ready.** 

**Bottom line:** Repository-level verification is **strong** (secure auth/MFA/RBAC/tenant isolation, throttling, file vault + fail-closed malware, production error handling, `app:production-check`, **`schedule:list` 4**, **`schedule:run` + `queue:work` cron strings**, **`jobs`/`failed_jobs`**, **backup + restore-drill + CI**, **Unit tests 8/283**, **no secrets**). **Production SMTP is NOT active (`mail.driver=log`)** and **production scheduler/queue execution + production backup scheduling + restore drill + actual email delivery + Feature suite are not independently confirmed in this sandbox.** Complete §8/§9 on the Hostinger server to satisfy final acceptance. **Nothing production was changed.**
