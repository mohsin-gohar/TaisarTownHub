# Production Deployment Plan — TaisarTownHub

**Hostinger shared hosting. Production path:** `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`. **Domain `taisartownhub.com`. No `eventshub.site`.** Date 2026-12-03.

**No automatic deployment. No production `.env` modification. No production migration. No `APP_KEY` change. No secret output. No purchase. No payment. No `migrate:fresh`,`db:wipe`,`DROP DATABASE`, destructive SQL. No production data deletion. `MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true`,`FILE_VAULT_ENCRYPTION=true`. `QUEUE_CONNECTION=database`,`CACHE_STORE=database`.** Final rollout requires **explicit user authorization after reviewing plan + actual evidence.** 

**Current status: BLOCKED / NOT READY.** See `PRODUCTION_READINESS_FINAL_REPORT.md`,`PRODUCTION_BACKUP_RESTORE_REPORT.md`,`R2_UPLOAD_DOWNLOAD_VERIFICATION_REPORT.md`,`AGENCY_STORAGE_QUOTA_MYSQL_VERIFICATION_REPORT.md`.

## Current verified baseline (not production re-verified here)

- `repair/complete-audit-20261201`, HEAD `2ff7560b07256b475a203ac54ccfaaa4061397a7`, uncommitted preserved.
- PHP sandbox 8.2.12, Composer 2.10.3, Laravel 12.73.0; `pdo_mysql`,`mysqli`,`mysqlnd`.
- `league/flysystem-aws-s3-v3` `^3.35`,`3.35.3`,`aws/aws-sdk-php`, lock,`composer validate`,`composer install --dry-run`.
- `Unit 27/340`; `Feature Agency...20/75+3/34+...`; `npm verify` lint+tests183+build+bundle; `git diff --check`.
- **2GB quota verified on isolated MariaDB 10.4.32 + real two-process, not production MySQL8.**
- **R2 not connected; no creds; `r2:smoke` blocked; no production R2.**
- **`app:production-check` local FAILED `APP_DEBUG`,`DB`,`APP_ENV`,`MALWARE...local`,not production.**
- `/api/health` live HTTP200 `Mysql`,`queue=database`,`cache=database`,`malware=true fail_closed`,`vault`,`mail=log`.
- `schedule:list` 4; no production `schedule:run`; no production `queue:work`; no production `failed_jobs`; no actual SMTP; no production backup/restore; no production scanner evidence.

## Mandatory production checklist (must pass before rollout)

1. **Production runtime:** SSH only if allowed; `php -v`; `php artisan --version`; `php -m` check `PDO`,`pdo_mysql`,`mysqlnd`,`openssl`,`mbstring`,`json`,`fileinfo`,`gd`,`zip`,`curl`,`intl`,`bcmath`,`sodium`,`pcntl`,`proc_open`,`allow_url_fopen`,`memory_limit`,`upload_max_filesize`,`post_max_size`,`max_execution_time`; `PHP >=8.2`; `innodb`. No root/VPS assumption; no Docker/Redis/Supervisor. 
2. **MySQL/MariaDB:** production version; `DB_*`; `DB_CONNECTION=mysql`,`DB_HOST`,`DB_PORT`,`DB_DATABASE`,`DB_USERNAME`,`DB_PASSWORD`,`DB_URL=""`; **not `taisartownhub_quota_test`,`taisartownhub_test`; no print**. `mysql` `SELECT VERSION`,`SELECT 1`,`information_schema`,`CHECK TABLE`. 
3. **Isolated production-like MySQL8 test DB:** not production; verified backup; run full tests + `migrate`,`migrate:status`,`CHECK TABLE`, concurrency; no `migrate:fresh`,`db:wipe`,`DROP`. 
4. **Composer:** committed `composer.json`,`composer.lock`; production `composer install --no-dev --optimize-autoloader --no-interaction`; no `composer require` production; `composer validate`. 
5. **Frontend:** `npm ci`; `npm run verify`; no private `VITE_*` R2/SMTP/DB keys; frontend doesn't need R2. 
6. **Migration compatibility:** `php artisan migrate:status`,`schema`,`CHECK TABLE`. Add `agency_storage_quotas`,`agency_storage_reservations`; existing `agency_storage_quota_tables`. no. `documents`,`document_versions`,`media_files`,`document_quarantines`,`jobs`,`job_batches`,`failed_jobs`. 
7. **R2:** `R2_ACCOUNT_ID`,`R2_ACCESS_KEY_ID`,`R2_SECRET_ACCESS_KEY`,`R2_BUCKET`,`R2_ENDPOINT`,`R2_REGION=auto`,`R2_ROOT`,`R2_URL`,`R2_USE_PATH_STYLE_ENDPOINT`,`AGENCY_DOCUMENTS_DISK`. private+scoped. `composer install`. `php artisan r2:smoke`. no `AGENCY_DOCUMENTS_DISK=r2` until pass. no customer. no. 
8. **SMTP:** `MAIL_MAILER=smtp`,`MAIL_SCHEME=smtps`,`MAIL_HOST=smtp.hostinger.com`,`MAIL_PORT=465`,`MAIL_USERNAME=noreply@taisartownhub.com`,`MAIL_PASSWORD`,`MAIL_FROM_ADDRESS=noreply@taisartownhub.com`,`MAIL_FROM_NAME="TaisarTownHub"`; preserve; no `MAIL...` print. `config:cache`. `app:production-check`. actual email + verify + reset + queued. 
9. **Cron no duplicates:** exact scheduler + queue. no. 
10. **Malware:** `MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true`,`MALWARE_SCANNER=clamav`,`CLAMSCAN_COMMAND`,`CLAMD_SOCKET`,`CLAMD_TIMEOUT`,`MALWARE_SCAN_LOG_SKIPPED`; real scanner; `MalwareScanner`,`scan_status`; no `clamav` local shared claim; no bypass; `FILE_VAULT_ENCRYPTION=true`,`APP_KEY`,`vault`. `php artisan vault:encrypt --dry-run`,`vault:purge-quarantine --dry-run`. 
11. **Backups:** see `PRODUCTION_BACKUP_RESTORE_REPORT.md`. no production deploy. 
12. **2GB quota:** `php artisan migrate`, no; `GET`,`PATCH`; `AgencyStorageQuotaService::reconcile`,`PlanLimits`; `storage_mb=0` not unlimited; no `used+reserved`. no. 
13. **Production readiness:** `php artisan app:production-check` (not `--strict` until all). `APP_ENV=production`,`APP_DEBUG=false`,`APP_URL`,`FRONTEND_URL`,`APP_API_PREFIX`,`CORS`,`SANCTUM`,`SESSION_SECURE_COOKIE`,`BCRYPT_ROUNDS`,`LOG`,`SANCTUM`,`JWT`,`RATE`,`CSP`. no. `APP_KEY` unchanged. 
14. **Caches:** `php artisan config:clear`,`cache:clear`,`route:clear`,`view:clear`,`event:clear`,`compiled`,`package:discover`,`php artisan optimize`; `config:cache`,`route:cache`,`view:cache`; `queue:restart`. **no `.env` edit after cache without clear/rebuild.** 
15. **Full regression safe tests + browser.** no customer data. no. 

## Cron (re-verify; no duplicate)

Scheduler:
```sh
* * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan schedule:run
```
Queue:
```sh
* * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50
```
**Use the exact production path `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`.** 
`/usr/bin/php`,`artisan`. no duplicate. `schedule:list`,`schedule:test`,`schedule:run`,`queue:restart`, harmless no-email job, `jobs`,`failed_jobs`,`job_batches`,`queue:failed`,`storage/logs`, hPanel output. `QUEUE_CONNECTION=database`,`retry_after=90`,`after_commit`,`timeout=45`,`max-time=50`. no production evidence. 

## SMTP status
not verified; live `mail=log`. no actual. no. 

## R2 status
not connected. no. no `AGENCY_DOCUMENTS_DISK=r2`. no. 

## Exact deployment sequence (only after all checks + explicit authorization)

**Do not run now.** 
1. Preserve git work; inspect `git status`; no force; no discard. 
2. Backup production DB + files + `.env` + `APP_KEY` + `storage` + `quarantine` + public + R2 metadata; backup `agency_storage_*`. `mysqldump --single-transaction --routines --triggers --events`,`MYSQL_PWD`,`gzip`,`sha256`,`umask077`,`700`, offsite; `scripts/backup.sh`. no print. 
3. Deploy artifact to production `backend`; **not** `.env`; `APP_KEY`. 
4. `composer install --no-dev --optimize-autoloader --no-interaction`. 
5. `php artisan migrate:status`; verified backup; **`php artisan migrate --force`** only; no. `CHECK`. 
6. `php artisan config:clear`,`cache:clear`,`route:clear`,`view:clear`,`compiled`,`php artisan optimize`,`queue:restart`. no `.env`. 
7. R2 `r2:smoke` isolated; `AGENCY_DOCUMENTS_DISK=r2` only after; `config:cache`. no production switch before. 
8. `php artisan app:production-check`; `/api/health`; `/up`; `migrate:status`; `schedule`. 
9. safe actual upload/download test with authorized test account/no customer. 
10. `vault:encrypt --dry-run`,`vault:purge-quarantine --dry-run`,`r2`. no. 
11. `vault:encrypt` only after backup + verified? existing; no. 
12. `schedule`; `queue`. 
13. post-check logs sanitized; `reconcile`. 
No production action performed. 

## Rollback sequence
- no `APP_KEY` regen; no `DROP`. 
1 stop queue `queue:restart`, `schedule`; no. 
2 restore app previous release; no `.env` clobber; no force. 
3 `AGENCY_DOCUMENTS_DISK=documents`,`FILESYSTEM_DISK` previous,`MAIL...`,`MALWARE...`,`FILE...`,`R2...`. no. `config:clear`,`config:cache`,`optimize`,`queue:restart`. 
4 restore DB only from verified backup into isolated/test then authorized; **never restore over production**; no `migrate:reset`,`db:wipe`,`DROP`. 
5 restore files/R2 no delete source; no. 
6 `app:production-check`,`/api/health`,`reconcile`,safe download. no. 
**Additive `agency_storage_*` not auto-dropped.** 

## `eventshub.site` no. 

## `PRODUCTION_DEPLOYMENT_PLAN` no production. no secrets. no.
