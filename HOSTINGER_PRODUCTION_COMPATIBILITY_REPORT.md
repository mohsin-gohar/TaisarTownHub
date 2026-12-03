# Hostinger Production Compatibility Report — TaisarTownHub

**Date:** 2026-12-03  
**Scope:** Repository/local inspection + manual verification checklist. **No production SSH/hPanel access in this session. No production values assumed.** No changes made to Hostinger.

## Status labels

**Implemented locally** / **Tested locally** / **Verified on live Hostinger** (only `/api/health` signals) / **Requires manual setup** / **Blocked** (no Hostinger access) / **Requires credentials**.

## 1. Known facts

| Item | Evidence | Status |
|---|---|---|
| Local PHP | PHP 8.2.12 (CLI), ZTS, Zend OPcache; Composer 2.10.3; Laravel 12.73.0 | Tested locally |
| Composer requirements | `php:^8.2`, `laravel/framework:^12.0`, `sanctum:^4`, `socialite`, `tinker`, `league/flysystem-aws-s3-v3:^3.35`, `firebase/php-jwt`, `stripe/stripe-php` (dependency only; **no payment gateway enabled**) | Implemented locally; `composer validate` passes |
| Live production health | `GET https://taisartownhub.com/api/health` HTTP 200, `Mysql connected`, `queue=database`, `cache=database`, `mail=log`, malware enabled/fail-closed, vault enabled | Verified on live Hostinger (config/connectivity signals only) |
| Production PHP version/extensions | **Not measured** — no SSH/hPanel in this session | Requires manual setup; Blocked |
| Production DB engine/version | **Not measured** — do not assume MySQL 8 | Requires manual setup; Blocked |
| Local DB used for feature/concurrency | Isolated MariaDB 10.4.32 on port 3307 (`taisartownhub_quota_test`), temp datadir; not production | Tested locally (MariaDB only) |

## 2. Required PHP extensions (manual check)

Run in the Hostinger backend directory (or hPanel PHP configuration):

```sh
php -v
php -m
php -i | grep -Ei 'memory_limit|upload_max_filesize|post_max_size|max_execution_time|allow_url_fopen|openssl|curl'
```

Must be present: `pdo_mysql`, `mysqli`/`mysqlnd`, `openssl`, `mbstring`, `json`, `fileinfo`, `curl`, `zip`, `gd`, `intl`, `bcmath`, `sodium`, `session`, `tokenizer`, `xml`, `ctype`, `dom`, `filter`. `pcntl`/`proc_open` are only required for the **local** ClamAV CLI path; the selected remote HTTPS scanner needs outbound cURL + TLS instead. Recommended: PHP ≥8.2, `memory_limit` ≥256M, `upload_max_filesize`/`post_max_size` ≥ configured `storage.max_upload_mb` (default 25MB), `max_execution_time` ≥60.

## 3. Database engine/version (manual check)

```sql
SELECT VERSION();
SELECT @@version_comment;
SHOW ENGINES;  -- InnoDB must be supported/default
```

**Do not assume MySQL 8.** Local verification used MariaDB 10.4.32 only. The migrations used by quota work (`string` primary keys, `unsignedBigInteger`, nullable `json`, indexes, foreign keys with `cascadeOnDelete`/`nullOnDelete`, `timestamps`) are broadly compatible with MySQL 5.7+/8 and MariaDB 10.2+, but must be exercised on the actual Hostinger engine before production migration. `lockForUpdate` requires InnoDB.

## 4. Isolated compatibility test plan (manual)

1. Create a **scratch database on the same engine/version as production**, separate from the app DB. **Requires manual setup.**
2. Run migrations on the scratch DB only (`php artisan migrate --database=<scratch>` if configured, or a dedicated connection). Never run destructive commands.
3. `php artisan migrate:status`; `CHECK TABLE` on `agencies`, `documents`, `document_versions`, `media_files`, `document_quarantines`, `agency_storage_quotas`, `agency_storage_reservations`, `jobs`, `failed_jobs`, `job_batches`.
4. Run: Unit suite (local result **43 passed / 382 assertions**), quota enforcement + real two-process concurrency, vault/malware/tenant feature suites, `app:production-check`.
5. Verify JSON column behavior, index lengths (utf8mb4), FK creation, `SELECT ... FOR UPDATE` contention, transaction isolation, and `agency_storage_reservations.token` uniqueness.
6. Capture sanitized evidence; destroy the scratch DB after verification.

## 5. Filesystem / permissions (manual)

- `backend/storage/framework/{cache,sessions,views}`, `storage/logs`, `storage/app/private`, `storage/app/private/documents`, `storage/app/private/quarantine`, `storage/app/public` writable by the PHP user (`app:production-check` checks 7/7 locally).
- `.env` mode `600`; private disks outside web root; no `storage:link` to private disks; only `app/public` is linked.
- Hostinger cron must invoke `/usr/bin/php .../artisan schedule:run` and the queue worker exactly as in `PRODUCTION_DEPLOYMENT_PLAN.md`; no duplicates.

## 6. External HTTPS connectivity (manual)

The remote scanner requires Hostinger → scanner HTTPS egress on 443 with valid TLS. Verify from the Hostinger backend:

```sh
curl -sS -o /dev/null -w '%{http_code}\n' https://<private-scanner-host>/health
```

Do not disable TLS verification. R2 also requires outbound HTTPS to `<account>.r2.cloudflarestorage.com`.

## 7. Status summary

| Area | Status |
|---|---|
| Local PHP/Composer/Laravel | Tested locally |
| Code compatible with Laravel 12 / PHP 8.2 | Implemented locally; `php -l`, `composer validate`, Unit 43/382 pass |
| Actual Hostinger PHP version/extensions/limits | **Requires manual setup; Blocked** |
| Actual Hostinger MySQL/MariaDB engine + version | **Requires manual setup; Blocked** |
| Production migration safety on actual engine | **Blocked** until isolated scratch test passes |
| Cron/queue execution | Requires manual setup |
| External HTTPS to scanner/R2 | Requires manual setup; Blocked |
| Production deployment | Not authorised; Blocked |
