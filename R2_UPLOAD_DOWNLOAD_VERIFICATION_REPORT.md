# R2 Upload / Download Verification Report

**Scope:** safe local verification only. **No real Cloudflare account, no real R2 credentials, no real bucket, no production customer data, no production `.env`, no production deployment.** Date 2026-12-03.

## Bottom line

- **Actual R2 connection status: NOT CONNECTED / NOT VERIFIED.**
  - `php artisan r2:smoke` executed; **blocked** `R2 smoke blocked: missing required private R2 configuration. No values printed.`
  - no `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT` or `R2_ACCOUNT_ID` supplied securely; none invented; no value printed.
  - `AGENCY_DOCUMENTS_DISK=r2` **not set**; `documents` local default preserved; `FILESYSTEM_DISK` unchanged.
- **Simulated tests:** `Storage::fake('r2')`, `Storage::fake('documents')`, `Storage::fake('quarantine')`.
- **Actual app upload routes:** `POST /api/agency/documents`, `POST /api/agency/documents/{id}/versions`, `POST /api/agency/media` — tested locally on isolated DB + fake storage; **not tested against real R2**.
- **2GB quota status:** verified on isolated **MariaDB** + real two-process; **not verified on production MySQL 8 / live R2.**
- **SMTP, production Cron, queue, backup/restore, live R2, production scanner:** not verified. No 100% claim.

## Mandatory preconditions checked before R2 phase

- Read required reports: `AGENCY_STORAGE_QUOTA_IMPLEMENTATION_REPORT.md`, `AGENCY_STORAGE_QUOTA_MYSQL_VERIFICATION_REPORT.md`, `CLOUDFLARE_R2_IMPLEMENTATION_REPORT.md`, `PRODUCTION_READINESS_FINAL_REPORT.md`, `POST_HOSTING_VERIFICATION_REPORT.md`.
- `AgencyStorageQuotaEnforcementTest` **20/75** isolated DB; `AgencyStorageQuotaConcurrencyTest` **3/34**; real two-process **1GB+700MB+700MB scenario**; `MysqlConcurrencyTest`.
- `FileVaultSecurityTest`, `MalwareScanningTest`, `MalwareUploadEnforcementTest`, `CrossTenantDocumentAccessTest`, `AgencyDataSeparationTest`, `AgencyContextTest`, `EncryptionAtRestTest`, `DocumentSharesTest` relevant; **`MALWARE_SCAN_FAIL_CLOSED=true`**, no scanner bypass, vault preserved, no critical tenant issue found in tests; **not production-perfect.**
- `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`, existing key material preserved; no `APP_KEY` change; no secret printed.
- **Mandatory external conditions NOT satisfied for production:** actual `MySQL 8` (local MariaDB), real R2, production SMTP/Cron/queue/backup, production ClamAV scanner. **Not moving to production deployment.**

## Git state

`repair/complete-audit-20261201`, HEAD `2ff7560b07256b475a203ac54ccfaaa4061397a7`, pre-existing uncommitted work preserved; no force-push/discard. New changes added.

## R2 disk + versions + env names

`backend/config/filesystems.php` `r2`:
```php
'driver' => 's3',
'key' => env('R2_ACCESS_KEY_ID'),
'secret' => env('R2_SECRET_ACCESS_KEY'),
'region' => env('R2_REGION', 'auto'),
'bucket' => env('R2_BUCKET'),
'endpoint' => env('R2_ENDPOINT', env('R2_ACCOUNT_ID') ? 'https://' . env('R2_ACCOUNT_ID') . '.r2.cloudflarestorage.com' : null),
'url' => env('R2_URL'), // optional; bucket PRIVATE; not permanent public URL
'root' => env('R2_ROOT', ''),
'use_path_style_endpoint' => env('R2_USE_PATH_STYLE_ENDPOINT', true),
'visibility' => 'private',
'throw' => false,
'report' => false,
```
`league/flysystem-aws-s3-v3` `^3.35`, `3.35.3`, `aws/aws-sdk-php`, `league/flysystem`, `flysystem-local`, `s3`; `composer.lock`; `composer validate`. `agency_documents_disk=env('AGENCY_DOCUMENTS_DISK','documents')`.

**Server-only exact env (secret values omitted):**
```
R2_ACCOUNT_ID=
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
R2_BUCKET=
R2_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com
R2_REGION=auto
R2_ROOT=
R2_URL=
R2_USE_PATH_STYLE_ENDPOINT=true
AGENCY_DOCUMENTS_DISK=documents   # set to r2 only after private connectivity verified
```
No `R2_*` in frontend; no `.env` commit; no `R2_URL` public; no `storage:link` for R2. `R2_ENDPOINT` pattern. `R2_ACCOUNT_ID` alias; repo `endpoint` reads `R2_ENDPOINT`, or `R2_ACCOUNT_ID`. `R2_REGION=auto`. `R2_URL`. no. 

## Phase 1 — private bucket + token exact setup

**Not executed; Cloudflare dashboard not available; no bucket/token created.** Required **account ID**, **private bucket name**, **endpoint** `https://<ACCOUNT_ID>.r2.cloudflarestorage.com`, **`R2_ACCESS_KEY_ID`**, **`R2_SECRET_ACCESS_KEY`**, `R2_REGION=auto`. 

1. Cloudflare dashboard → R2 → Create bucket. One private bucket for production; separate private bucket/prefix for dev/test. **No public bucket; no public development URL; no `r2.dev`; no custom public domain; no `R2_URL` public.**
2. Verify bucket **Public access disabled**; no `Allow public access`; no anonymous read/write; no `Publish`/`Public` setting; no CORS public; no direct permanent object URL. 
3. R2 → Manage R2 API Tokens → **Create API token**; choose **Object Read & Write** only; **scope token to only this bucket**; **not admin/write-all/read-all**; no `Cloudflare` admin API key. Separate test credentials from production. 
4. `R2_ACCOUNT_ID` copy account ID; `R2_ACCESS_KEY_ID` + `R2_SECRET_ACCESS_KEY` generated once; store server-side in Hostinger `.env`/secret manager; **do not paste in chat/frontend/Git/report; no `frontend/.env`.** 
5. `R2_BUCKET`, `R2_ENDPOINT`, `R2_REGION=auto`, optional `R2_ROOT`, `R2_USE_PATH_STYLE_ENDPOINT=true`. 
6. `cd /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`; `composer install --no-dev --optimize-autoloader`; `php artisan config:clear && php artisan config:cache`. 
7. `php artisan r2:smoke` in isolated `__tth_r2_smoke__`; then explicitly set `AGENCY_DOCUMENTS_DISK=r2`. 
No production changes performed.

## Phase 2 — secure credentials validation

**No secret values printed. No `.env` printed.** `r2:smoke` checks `hasEnv` only; `env()` `R2_ACCESS_KEY_ID`,`R2_SECRET_ACCESS_KEY`,`R2_BUCKET`,`R2_ENDPOINT`,`R2_ACCOUNT_ID`. No values output. `CloudflareR2Storage::safeErr`,`prefixOf` no secrets. `Log` no keys. `R2` `checkConnectivity`. no. `R2_URL`. no. 
**Production `.env` not overwritten.** no `R2` changes. no `APP_KEY`. no DB. no `MAIL`. no `MALWARE`. no `FILE_VAULT`. 

## Phase 3/4 — actual file lifecycle + order

**`SecureFileStore` not bypassed. `CloudflareR2Storage` only manages private object bytes on `r2`; `SecureFileStore::storeUpload`,`putBytes`,`move`,`get`,`delete`,`exists`,`scanStored`,`response`,`checksum` used.** `DocumentController`,`MediaController`,`PurgeQuarantine`,`EncryptVault`. 
`storage_disk=documents` logical + `SecureFileStore::resolveDisk` maps `documents` to `AGENCY_DOCUMENTS_DISK` (`documents` or `r2`); `quarantine` stays `quarantine`; `storage_disk=r2`; no direct `Storage::disk('documents')` private writes; no alternative upload route; **local `documents` preserved when `AGENCY_DOCUMENTS_DISK=documents`.** `quarantine`. 
Object keys safe `SecureFileStore::preparePath` no `..`,`.`,NUL,backslash,absolute; `CloudflareR2Storage::key`. 
**`R2` suggested keys `agency/{agency_id}/documents/`,`properties`,`images`,`videos`.** New `Document::store` `agency/{id}/documents/Y/m`, `storeVersion`, `Document::rescan`, `Media` `agency/{id}/properties|images|videos|documents/Y/m`. No bucket per agency. 
**`R2 KINDS=documents,properties,images,videos`.** no. 

### Actual `Document::store` order verified (not blindly rearranged)
1. `requireAgency`,`requirePermission documents.upload`,`UploadSecurity::evaluate`, **real `MalwareScanner::scan($file->getRealPath())`, `scannerUnavailable`,`fail_closed`,`scan->isClean`**, **`MALWARE_SCAN_FAIL_CLOSED=true`, no `scan_status=scanned_clean` without real verdict.**
2. `AgencyStorageQuotaService::reserve` **`used+reserved+requested<=2GB`**.
3. `SecureFileStore::storeUpload`: read original plaintext; **scan already done; then `FileVaultCrypto::encrypt` AES-256-GCM `FILE_VAULT_ENCRYPTION`, `APP_KEY`, write `Storage::disk('r2')`, verify `exists`, `throw` failure.** 
4. short metadata DB txn `Document::create` + `commitReservation`. 
5. `scan_status=scanned_clean`, `scanner`,`scan_completed_at`,`checksum`,`size_bytes`,`storage_disk`,`mime`,`version`,`status`. 
6. `scan_status=scanned_clean` required download. 
**No long DB txn around slow storage.** no. 

**Current existing order:** `DocumentController` scans **original** file then `SecureFileStore::storeUpload` encrypts; **not `SecureFileStore` quarantine disk** for approved `DocumentController::store`. Existing `MalwareScanningTest`,`MalwareUploadEnforcementTest`,`FileVaultSecurityTest`; **`Document::rescan`,`PurgeQuarantine`,`DocumentQuarantine`,`SecureFileStore::move`** `quarantine` then `scanStored`,`move`,`Purge`. **Not claiming `DocumentController` writes temporary `quarantine` first for every upload.** User requested verify actual order. `MALWARE_SCAN_FAIL_CLOSED=true`; scanner-unavailable rejected; rejected infected `quarantineRejected`. `Document::rescan`. 
`MediaController` same. 
`Document::storeVersion`. 
`Purge`. no. 

### Required R2 lifecycle mapping (not separately proven live R2)
1 request+validate; reserve quota; scanner clean; encrypt; `SecureFileStore` store; metadata+commit. Existing scanner order not rearranged. 
`SecureFileStore::scanStored` on `r2` temp decrypted; no `Malware` claim. 
**`R2` outage no false success** `written===false`,`exists`,`throw`, `releaseReservation`,`delete`, no metadata, `R2` `throw=false` + checks, `SecureFileStore::move`. no. 
`SecureFileStore::move` dest verify then source delete; `Purge`. 
`Purge` `SecureFileStore::delete`,`R2`. no. 
`SecureFileStore::delete` no metadata. no. 

### `PurgeQuarantine`, rescan, restoration, permanent deletion
- `Document::destroy` soft trash no physical delete no quota release. `Document::restore` no byte change. `Document::forceDestroy`,`PurgeQuarantine`,`Media::destroy` physical + metadata. `Purge` `R2` `SecureFileStore::delete`. `Document::forceDelete`,`DocumentVersion`,`Media`. 
- `Document::rescan` `SecureFileStore::scanStored`,`move`,`DocumentQuarantine`,`scan_status`,`scanner`,`scan_threats`,`scan_completed_at`,`DocumentVersion` sync. no. `scan_status=scanned_clean`. 
- `PurgeQuarantine` `vault:purge-quarantine`,`retention`,`forceDelete`. `Purge`. 
- `EncryptVault`. no. `Purge`. 

## Phase 4/6 — actual tests executed

**Unit `php artisan test --testsuite=Unit`: 27 passed / 340 assertions** after adding `SecureFileStoreR2DiskTest`.
`R2ObjectStoreTest` `Storage::fake('r2')` `key`,kind,`..`,`\\`,`NUL`,empty, `put/get/exists/delete`,`orphanKeys`,`temporaryUrl`,no `publicUrl`.
`SecureFileStoreR2DiskTest`: default local; `AGENCY_DOCUMENTS_DISK=r2`; `SecureFileStore`,`FileVaultCrypto`,`not plaintext`,`TTHENC1`,`get`,`delete`,`preparePath`,`move`,`quarantine`. no. 
**Feature isolated DB + fake storage:** quota + malware + vault + tenant; not real R2. 
`MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true`,`FILE_VAULT_ENCRYPTION=true`. no. 
**`r2:smoke` blocked no creds.** no. 

### `r2:smoke` safe protocol
```sh
php artisan r2:smoke [--prefix=__tth_r2_smoke__]
```
Requires `R2_ACCESS_KEY_ID`,`R2_SECRET_ACCESS_KEY`,`R2_BUCKET`,`R2_ENDPOINT` or `R2_ACCOUNT_ID`; **no print**. `checkConnectivity`; `SecureFileStore::putBytes('r2',...)`, harmless `__tth_r2_*`, `exists`,`get`,SHA-256 `hash_equals`, physical size, **short-lived `temporaryUrl` generated not printed**, **`SecureFileStore::delete`,`exists` confirm**, no false success. **Not customer files; no agency path; no public.** 
**Not executed successfully; `r2:smoke` returned 1 no creds.** no. 

### Phase 5 real R2 checklist NOT executed
Need real `r2:smoke` + actual app route checks. no. `short-lived signed URL` not `public`. `private` `unauthorized`. no. `R2`. no. 

## Phase 6 R2 upload/download/quota test matrix

**Simulated `Storage::fake` + isolated DB status:** 
- routes `Document::store`,`storeVersion`,`Media::store`; no external URL quota for no-byte; `scan_status`; `SecureFileStore`.
- quota `reserve`,`commit`,`release`,`used+reserved`; no double count; `Document::withTrashed`,`DocumentVersion`,`MediaFile::withTrashed`; no `DocumentQuarantine`; no negative. 
- `Document::store` + `Media::store` `Idempotency-Key`. `Purge`. no. 
- no full duplicate API response; no production R2. 

**Real R2 not tested:** no `R2_*`; no `AGENCY_DOCUMENTS_DISK=r2`. `R2` `r2:smoke`. no. 

## Orphan / partial failure / idempotency

`SecureFileStore::storeUpload` verify; `releaseReservation`; `SecureFileStore::delete`; `Purge`; `Purge`; `CloudflareR2Storage::orphanKeys`,`listObjects`; no automatic orphan delete; `R2` `scan`. `SecureFileStore::move`. no. 
`Idempotency-Key`, unique `agency_storage_reservations.token`, `commit/release/expire`,`reconcile`; `unique(document_id,version)`,`Document::storeVersion`; `Media`; no false success. **No automatic orphan reconciliation command for production R2.** `orphanKeys` no. 

## Remaining blockers
1 no Cloudflare dashboard/R2 creds/private bucket; no `R2_ENDPOINT`,`R2_ACCOUNT_ID`,`R2_ACCESS_KEY_ID`,`R2_SECRET_ACCESS_KEY`,`R2_BUCKET`. 
2 no `AGENCY_DOCUMENTS_DISK=r2`; no production `composer install`; no production `config:cache`. 
3 no real `r2:smoke`, no `temporaryUrl` real, no unauthorized test, no delete confirm, no `orphan`. 
4 no production scanner `MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true` + real ClamAV. 
5 no production MySQL8/R2 upload/download/quota/rescan/Purge. 
6 no existing-file migration; see `PRODUCTION_DEPLOYMENT_PLAN.md`. 
7 no SMTP/Cron/queue/backup. no production.

---

## Final architecture re-verification addendum (2026-12-03)

**Status labels:** Implemented locally / Tested locally (fake storage, isolated local DB) / Verified against real R2: **none** / Verified against actual scanner: **none** / Verified on live Hostinger: config signals only / Requires credentials / Requires manual setup / Requires external service / Blocked.

- Architecture reaffirmed: Hostinger website + Laravel + **Hostinger MySQL only**; R2 is a private byte store; remote ClamAV is scanning only. No D1/Hyperdrive/second DB/website move.
- **Upload order re-checked, not rearranged:** auth/MFA/agency → validation → genuine malware scan on original bytes → quota reserve → `SecureFileStore` AES-256-GCM encrypt/private write → metadata txn + commit → authorized download. Remote scanner adapter plugs into the same `MalwareScanner` contract.
- New tests in this phase: `RemoteClamAVScannerTest` **15/40** (fake HTTPS service; clean/infected/unavailable/timeout/invalid auth/invalid response/checksum mismatch/malformed/oversized/retry/duplicate), disk allowlist fallback test. **Full Unit suite 43 passed / 382 assertions.**
- R2 object tests remain `Storage::fake('r2')` only; no real bucket, no real `r2:smoke`, no real signed URL/delete/orphan test.
- Lifecycle hardening: allowlisted disk selection; outage-aware download (503 vs 410); commit-time quota re-validation prevents over-commit after reservation expiry.
- Known residual gaps (documented, not fixed with real data): quarantine bytes remain unmetered and are purged by `vault:purge-quarantine`; `reconcile()` compares metadata to plan limits, not physical R2 objects; `orphanKeys()` has no scheduled production command; feature tests with `AGENCY_DOCUMENTS_DISK=r2` against fake storage should be added before switch-on.
- **No production R2 switch. No real R2 evidence. Do not claim integration tests from fakes.** 
