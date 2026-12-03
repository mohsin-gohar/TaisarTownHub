# Production Backup & Restore Report

**No production backup/restore executed. No production data touched. No `migrate:fresh`,`db:wipe`,`DROP DATABASE`, no restore over production.** Date 2026-12-03. **Production readiness: BLOCKED / NOT VERIFIED.**

## Bottom line

- Current local repository has **backup scripts + safe restore-drill scripts**, but **no evidence of Hostinger production backup schedule, retention, location, integrity, actual production backup, or production restore drill.** No production `mysql`, no hPanel, no production `.env`, no production `storage`, no production R2.
- `/api/health` HTTP200 `Mysql connected`; `app:production-check` **not production**. no. 
- `agency_storage_quotas` + `agency_storage_reservations` must be included; R2 separate object backup. no. 

## Existing inspected

`scripts/backup.sh`,`backup.ps1`,`restore-drill.ps1`,`hostinger-diagnose.sh`; `deployment/hostinger-vps/backup.sh`,`restore.sh`,`rollback.sh`,`INSTALL.md`,`ENVIRONMENT.md`,`STAGING.md`,`smoke-test.sh`; `scripts/verify-redis-auth.sh`; `.github/workflows/docker-ci.yml backup-restore`; `backend/app/Support/LegacyBackfillBackup`; `deploy`; `PRODUCTION...`. 

**Shared Hostinger not assumed Docker/VPS.** `scripts/backup.sh` for shared `mysqldump`+tar; `scripts/restore-drill.ps1` Windows; `deployment/hostinger-vps` **requires Docker/MySQL service**; not claim works shared. `mysql`,`mysqldump`. no. 

## `scripts/backup.sh` shared script

`umask077`,`set -euo`,`/var/backups/taisartownhub`,`TTH_BACKUP_DIR`,`mkdir`,`mktemp`,`trap`; read `.env` no print `MYSQL_PWD`; `mysql`,`mysqldump --single-transaction --routines --triggers --events --hex-blob`,`gzip`,`gzip -t`,`Dump completed`,`CREATE TABLE`,`sha256sum`,`manifest-*.sha256`,`tth_db_`,`tth_vault_`,`mv`,`rm -- "$WORK"`; **no live data delete**; `storage/app/private/documents` `tar`, `tar -tzf`; `TABLE_COUNT`; **`BACKUP_RETENTION_DAYS` / `mtime +180 -print -delete` old backups**; **not auto scheduled in Laravel `routes/console.php`**; external Hostinger backup + cron. 
**Does not backup `quarantine`,`app/public`,`R2`,`.env`,`APP_KEY`,`R2` separately**; DB + `documents` only. 
**R2 object backup separate.** no. 

`scripts/backup.ps1` `mysqldump`,`MYSQL_PWD`,`Dump`,`gzip`,`sha`,`documents`; no `quarantine`. no. 

## `deployment/hostinger-vps/backup.sh`

`BACKUP_ROOT=/var/backups/taisartownhub`,`outside git`,`umask077`,`chmod700`,`MYSQL_PWD`,`mysqldump --single-transaction --routines --triggers`,`gzip`,`SHA256SUMS`,`private_vault`,`public_storage`,`metadata`,`BACKUP_RETENTION_DAYS`. **not scheduled; no shared Hostinger proof.** `restore.sh` `SHA256SUMS`,`gzip`,`tar`,`db_name`,`OVERWRITE_TARGET_DATABASE_AND_VOLUMES`, no auto `migrate reverse`,`Docker`,not shared; no. 

## `scripts/restore-drill.ps1`

**Safe model actual script; not executed.** `BackupDir`,`Scratch`,`AllowRemoteHost` default false loopback only,`sha256sum`,`gzip`,`Dump completed`, schema tables/indexes/FKs,`CHECK TABLE`,`orphan`, exact `COUNT(*)`,`INSERT` rowcount, `unique scratch`,`no pre-existing`, `drop only scratch`, `scratch verified`,`vault` traversal, `path`, no `.env` print. **`-AllowRemoteHost` only if safe+authorized; not production; no `taisartownhub_quota_test` production.** no. `restore.sh`. no. 

## PHASE 9 production backup requirements (not evidence)

Need verify hPanel:
- current Hostinger database backups facility, exact location, schedule, retention, version; **Weekly? previously reported not re-verified**; **not production evidence**.
- `mysql`/`mariadb` version; `mysqldump`; `MySQL 8` vs `MariaDB`.
- permissions `700`,`600`,`umask077`, no `.env` output, no secrets. 
- backup integrity `sha256sum -c`,`gzip -t`,`CHECK TABLE`, tables/FKs/indexes/row counts; `agency_storage*`,`documents`,`document_versions`,`media_files`,`document_quarantines`,`jobs`,`failed_jobs`. 
- pre-migration backup; `mysqldump --single-transaction`. 
- offsite. no. 

**Production backup command (only after authorization; not executed):** shared `scripts/backup.sh <protected-scratch>`; or VPS `deployment/hostinger-vps/backup.sh`. no. 

## Production file backups

- `storage/app/private/documents`, `storage/app/private/quarantine`,`storage/app/public`,`app/public`,`.env`,`APP_KEY`,`agency_storage...`, `agency...`,`storage`; `Purge`,`scan`,`encrypted`,`vault`. 
- local `documents` when `AGENCY_DOCUMENTS_DISK=documents`; quarantine local. 
- **R2 object backup/recovery:** private R2 `agency/{agency_id}/documents|properties|images|videos`, one private bucket; `R2` `orphan`; **no automatic `Purge` object removal in `CloudflareR2Storage::orphanKeys`;** no production R2. 
- **R2 versioning/copy to separate protected bucket/prefix + manifest + metadata DB match + checksum + `SecureFileStore::get` after `FileVaultCrypto`, authorization**; **don't delete source**; **`R2` no public**. no. 
- **`r2:smoke` doesn't backup.** no. 
- `PurgeQuarantine` + `vault:purge-quarantine` retention no production. no. 

## Phase 7 existing file migration inventory (not production)

No production inventory; **not automatically migrating.** No customer files. no. Required safe process below. 

### Inventory to produce on production (not executed)
- total files; total actual bytes; per agency; `documents` count/size; `document_versions` count/size; `media_files`; `document_quarantines`; `status`; `scan_status`; `storage_disk`; `disk_path`; `checksum`,`size_bytes`,`mime`,`version`,`deleted_at`,`agency_id`; `storage` `documents`,`quarantine`,`app/public`,R2; `documents` + `document_versions` + `media`; **actual stored object vs metadata**; `orphanKeys`,`Purge`; **missing-file records**; **existing encryption state `TTHENC1`,`FileVaultCrypto::isEncrypted`,`FileVaultCrypto::decrypt`,`APP_KEY`,`FILE_VAULT_ENCRYPTION`**; `FileVaultSecurityTest`; no `APP_KEY` print. 
- `usedBytes` `PlanLimits`,`reconcile`. no. 

### Safe R2 migration process (NOT executed; no source delete)
1 backup DB + local files + `.env` + `APP_KEY`,`AGENCY_DOCUMENTS_DISK=documents`; `CHECK`. 
2 source inventory + `sha256`,`size`,`mime`,`metadata`,`scan_status`,`version`,`agency`. 
3 separate private R2 test bucket/prefix + scoped; `r2:smoke`. 
4 object-key mapping `agency/{agency_id}/documents...`,`properties`,`images`,`videos`,`quarantine`; no `..`; no. 
5 idempotent copy with deterministic keys + retry, `SecureFileStore`/`FileVaultCrypto`; `R2` `put` verify; `orphan`. no. 
6 checksum compare original plaintext + `SecureFileStore::get`,`checksum`, `size_bytes`,`mime`,`scan_status`,`version`,`storage_disk` update; `reconcile`. 
7 metadata verification no `disk_path` exposed; `hidden`. no. 
8 authorization `Document::findScoped`,`Media::where`,`scan_status`,`scan`,`private`; cross tenant tests. no. 
9 `scanStored` rescan + `MALWARE_SCAN_FAIL_CLOSED`, no `scan_status=scanned_clean` no. `Purge`. no. 
10 reconciliation report; `orphan`; missing; `used+reserved`. no. 
11 rollback `AGENCY_DOCUMENTS_DISK=documents`, no `DROP`, no source delete; `DB` restore verified. no. 
12 **do not delete source until `R2` + DB refs verified + separate backup.** no. 

## Deployment rollback

see `PRODUCTION_DEPLOYMENT_PLAN.md`. no. 

## SMTP/Cron/Queue unrelated production evidence

no. `MALWARE...`,`FILE...`,`APP_KEY`,`QUEUE`,`CACHE`,`MAIL`,`R2`. no. 

## Exact manual production checks (not run)

```sh
cd /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend
# no output of .env; no DB_PASSWORD; no APP_KEY; no R2
php artisan migrate:status
# use verified protected scratch; no production:
./scripts/backup.sh <PROTECTED_SCRATCH_DIR>   # from repo root
```
`mysql` `CHECK TABLE ...`,`information_schema`. no. 
**Restore only isolated scratch** `scripts/restore-drill.ps1 -BackupDir ... -Scratch ...` (loopback; no `-AllowRemoteHost` unless safe); no production. 
`no restore`. no. 

## Remaining blockers
no Hostinger hPanel/SSH/production access; no production backup evidence; no production `mysqldump`; no `MySQL8` isolated restored; no `restore-drill.ps1` actual; no offsite; no `R2` backup; no `quarantine`/public coverage; no `production Cron`; no `production SMTP`; no `production queue`. 
