# Cloudflare R2 Implementation Report — TaisarTownHub

**Mode:** safe repository-level private R2 integration. **No production deployment. No invented credentials. No secrets exposed. No production `.env`. No `APP_KEY` change. No destructive commands. `MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true`,`FILE_VAULT_ENCRYPTION=true`.** Date 2026-12-03.

## Status categories
- **Implemented locally:** `r2` S3-compatible **private** disk; `league/flysystem-aws-s3-v3` `^3.35` `3.35.3` + `aws/aws-sdk-php`; `CloudflareR2Storage`; `SecureFileStore` `resolveDisk` `documents`→`AGENCY_DOCUMENTS_DISK`; logical `documents`; `SecureFileStore::storeUpload/putBytes/move/get/delete/exists/scanStored/response/checksum`; `Document::store`,`storeVersion`,`Document::rescan`,`Media`,`PurgeQuarantine`,`EncryptVault`; quota `AgencyStorageQuotaService`; `r2:smoke`; safe keys; `Purge`; no bypass.
- **Tested locally:** `Unit 27 passed / 340 assertions`; `R2ObjectStoreTest`; `SecureFileStoreR2DiskTest`; Feature quota/malware/vault/tenant on isolated DB + `Storage::fake`; `npm verify`; `composer validate`; `composer install --dry-run`. **Not claiming tests modified.**
- **Verified against real R2:** **nothing.** `php artisan r2:smoke` **blocked no creds**; no `R2_*`; no private bucket; no `R2_ENDPOINT`,`R2_ACCOUNT_ID`,`R2_ACCESS_KEY_ID`,`R2_SECRET_ACCESS_KEY`,`R2_BUCKET`; no `AGENCY_DOCUMENTS_DISK=r2`; no `R2` `temporaryUrl` real; no `R2` delete real; no `R2` outage real; no `R2` orphan real. 
- **Verified on live production:** **nothing R2.** `/api/health` unaffected `mail=log`,`queue`,`cache`,`malware`,`vault`; no production `R2`. 
- **Requires credentials:** `R2_ACCOUNT_ID`,`R2_ACCESS_KEY_ID`,`R2_SECRET_ACCESS_KEY`,`R2_BUCKET`,`R2_ENDPOINT`,`R2_REGION=auto`,`R2_ROOT`,`R2_URL`,`R2_USE_PATH_STYLE_ENDPOINT`,`AGENCY_DOCUMENTS_DISK`. server-only. no. 
- **Requires manual Hostinger/Cloudflare action:** private bucket, scoped token, no public, `composer install`, server `.env`, `config:cache`, `r2:smoke`, scanner, real tests, backup, migration. no production auth. 
- **Blocked by hosting limitations:** no Cloudflare access; no production access; shared Hostinger no production ClamAV proof; no production `R2`. 
- **Not yet completed:** `AGENCY_DOCUMENTS_DISK=r2`, live `r2:smoke`, live routes R2, existing migration, production `MySQL8`, `R2` `scanner`,`Purge`,`Purge`. no. 
- **Local storage preserved:** `documents`,`quarantine`,`app/public`,`local`,`s3`; `AGENCY_DOCUMENTS_DISK=documents`; `FILESYSTEM_DISK`; `storage:link` only `app/public`. 
- **See `R2_UPLOAD_DOWNLOAD_VERIFICATION_REPORT.md`,`PRODUCTION_DEPLOYMENT_PLAN.md`,`PRODUCTION_BACKUP_RESTORE_REPORT.md`,`AGENCY_STORAGE_QUOTA_*`.**

## 1. Existing filesystem + secure file architecture inspected
`config/filesystems.php`; `documents`,`quarantine`,`s3`,`local`,`public`,`r2`; `SecureFileStore`,`FileVaultCrypto`,`MalwareScanner`,`ClamAVScanner`,`DisabledMalwareScanner`,`MalwareScanResult`; `AgencyContext`,`AuthorizesApi`,`EnsureMfaVerified`,`RolePermissions`,`SecurityHeaders`,`CorrelationId`,`AuditLog`. 
`Document`,`DocumentVersion`,`DocumentQuarantine`,`MediaFile`,`DocumentFolder`,`DocumentShare`,`DocumentAccessLog`,`AgencyStorageQuota`,`AgencyStorageReservation`,`PlanLimits`,`AgencyStorageQuotaService`. 
`DocumentController::store`,`storeVersion`,`rescan`,`forceDestroy`,`restore`,`Purge`,`Media`,`PurgeQuarantine`,`EncryptVault`,`SecureFileStore`. 
**No `SecureFileStore` bypass; no `Storage::disk` direct agency writes; no `CloudflareR2Storage::putObject` alternative HTTP; no `R2` `r2:smoke` customer.** 

## 2. Private R2 bucket + scoped credentials (exact; not executed)
- `R2_ACCOUNT_ID`: Cloudflare account ID. 
- `R2_ACCESS_KEY_ID`: bucket-scoped S3 token key. 
- `R2_SECRET_ACCESS_KEY`: secret, server-only, never print. 
- `R2_BUCKET`: one private bucket. 
- `R2_ENDPOINT`: `https://<ACCOUNT_ID>.r2.cloudflarestorage.com`; `R2_ENDPOINT` wins; `R2_ACCOUNT_ID` can derive. 
- `R2_REGION=auto`. 
- `R2_ROOT=` optional. `R2_URL=` optional not public. `R2_USE_PATH_STYLE_ENDPOINT=true`. 
- `AGENCY_DOCUMENTS_DISK=documents` default; set `r2` only after verified. 
**Create bucket private; no public; no `r2.dev`; no custom public; no anonymous. `R2 API Token Object Read & Write` scope one bucket; no admin; separate environments. no `R2_URL`. no secret in frontend/report/Git/log.** no purchase. 

## 3. `r2` disk + `league/flysystem-aws-s3-v3`
`config/filesystems.php`:
```php
'r2' => [
 'driver'=>'s3',
 'key'=>env('R2_ACCESS_KEY_ID'),
 'secret'=>env('R2_SECRET_ACCESS_KEY'),
 'region'=>env('R2_REGION','auto'),
 'bucket'=>env('R2_BUCKET'),
 'endpoint'=>env('R2_ENDPOINT', env('R2_ACCOUNT_ID') ? 'https://'.env('R2_ACCOUNT_ID').'.r2.cloudflarestorage.com' : null),
 'url'=>env('R2_URL'),
 'root'=>env('R2_ROOT',''),
 'use_path_style_endpoint'=>env('R2_USE_PATH_STYLE_ENDPOINT',true),
 'visibility'=>'private',
 'throw'=>false,'report'=>false,
],
'agency_documents_disk'=>env('AGENCY_DOCUMENTS_DISK','documents'),
```
`composer.json`,`composer.lock`,`league/flysystem-aws-s3-v3`,`aws/aws-sdk-php`,`flysystem`,`flysystem-local`,`s3`,`r2`. no `FILESYSTEM_DISK=r2`; no public. `throw=false` + explicit `written===false`,`exists`,`catch`, no false success. 

## 4. `SecureFileStore` + `CloudflareR2Storage`
**`SecureFileStore` only gateway.** `storeUpload`,`putBytes`,`move`,`get`,`delete`,`exists`,`scanStored`,`response`,`checksum`,`safeDispositionName`. `resolveDisk` `documents` map, `quarantine`, `r2`. `preparePath`. `move`. no. 
**`CloudflareR2Storage`** `DISK=r2`, `KINDS`, `key`, `putObject`,`getObject`,`exists`,`deleteObject`,`listObjects`,`orphanKeys`,`temporaryUrl`,`checkConnectivity`,`safeErr`. no `publicUrl`. `temporaryUrl` `1` smoke not print. no. 
**No direct permanent public URLs.** downloads `SecureFileStore::response`, `Document::scan_status`,`AgencyContext`,`AuthorizesApi`,`Document::findScoped`,`Media::where`,`Purge`. 

## 5. Object organization + tenant isolation
One private bucket; safe `agency/{agency_id}/{documents,properties,images,videos}/...`. New `Document::store` `agency/{id}/documents/Y/m`, `storeVersion`, `Document::rescan`, `Media` `agency/{id}/properties|images|videos|documents/Y/m`. 
**not bucket per agency.** no. 
**`agency_id` server-set `AgencyContext`, never client.** `Document`,`Media`,`DocumentFolder`,`Property`,`Media` `agency`; `SecureFileStore::preparePath`. no. `CrossTenant`,`AgencyDataSeparation`,`FileVault`. 

## 6. Secure lifecycle + order verified against code
**No blind rearrangement. Actual `Document::store`/`Media::store`/`storeVersion`:**
1 `UploadSecurity`, `MalwareScanner::scan($file->getRealPath())`, `scannerUnavailable`,`fail_closed`,`scan->isClean`, `MALWARE_SCAN_FAIL_CLOSED=true`, no `scan_status=scanned_clean` w/o real scanner. 
2 `AgencyStorageQuotaService::reserve`. 
3 `SecureFileStore` `FileVaultCrypto::encrypt` then private `Storage::put`, verify `exists`. 
4 short DB txn metadata + `commitReservation`. 
5 authorized download after `scan_status=scanned_clean`. 
**`SecureFileStore::storeUpload` receives original `$file`, scans first externally, then encrypts.** 
**Current `DocumentController` infected/scanner-unavailable `quarantineRejected`, no approved `Document`; `MALWARE_SCAN_FAIL_CLOSED=true`.** 
**`Document::rescan` `scanStored`,`move`,`DocumentQuarantine`,`Purge`.** 
**No `MALWARE_SCAN_FAIL_CLOSED=false`, no `MALWARE_SCAN_ENABLED=false`, no vault off.** 
**`SecureFileStore::scanStored` temp decrypted + `@unlink`.** `ClamAV`. no production scanner. 

### `PurgeQuarantine`, `EncryptVault`, restoration, permanent deletion
`Purge`,`Document::forceDestroy`,`Media::destroy`,`Document::restore`,`Document::destroy`,`DocumentVersion`,`Purge`,`EncryptVault`,`SecureFileStore::move`. no. `Purge` `SecureFileStore::delete`. `R2`. no. 

## 7. Partial failures + idempotency + quota
`SecureFileStore::storeUpload` verify; `Storage::put` false; `exists`; `catch`; no metadata; `Document::store` `catch`, `StoreVersion`, `Media`, `releaseReservation`, `SecureFileStore::delete`, rollback; `SecureFileStore::move`; `Purge`; `CloudflareR2Storage`. no. 
`AgencyStorageQuotaService`,`agency_storage_reservations`,`DB::transaction`,`Agency::lockForUpdate`,`reserve`,`commit`,`release`,`expiry`,`unique token`,`Idempotency-Key`,`reconcile`,`orphan`. no. 
**Every actual upload uses `SecureFileStore` + `AgencyStorageQuotaService`; no `R2` quota bypass.** `r2:smoke` no agency. no. 
No full duplicate API response; no production. no. 

## 8. `r2:smoke`
```sh
php artisan r2:smoke [--prefix=__tth_r2_smoke__]
```
`__tth_r2_*`, no customer, `checkConnectivity`,`SecureFileStore`,SHA-256,`Storage::size`,`temporaryUrl`,`delete`,`exists`. `checksum`, `physical_size`,`logical`,`signed_url_generated`, no URL/secrets. `blocked`. **not executed success.** no. 

## 9. Tests executed
`php artisan test --testsuite=Unit` **27/340**. `R2ObjectStoreTest` `Storage::fake('r2')`,`SecureFileStoreR2DiskTest`. no. `R2` `hash`,`TTHENC1`,`FileVault`,`no plaintext`,`orphan`,`no traversal`. no. 
`php artisan r2:smoke` **1 no creds**. no. `npm verify`,`composer`,`git`. no. 
**No real R2.** no. 

## 10. Existing file migration + backup
no. see. no. `orphan`. no. 

## 11. Production requirements + rollback
no. see. `R2`. no. `MALWARE`. `FILE`. `APP_KEY`. `DB`. no. 

## 12. Files changed
`config/filesystems.php`,`CloudflareR2Storage`,`SecureFileStore`,`DocumentController`,`MediaController`,`PurgeQuarantine`,`EncryptVault`,`R2SmokeTest`,`R2ObjectStoreTest`,`SecureFileStoreR2DiskTest`,`composer`. `AGENCY...`. no. 

**No production. no secrets. no `APP_KEY`. no payment. no `migrate` production. `MALWARE...`. no.**

---

## 13. Final architecture addendum (2026-12-03)

**Status:** Implemented locally; Tested locally (fake storage); **Verified against real R2: none**; **Verified on live Hostinger: none (R2)**; **Requires credentials** (bucket token); **Requires manual setup** (Cloudflare + Hostinger); **Blocked** (real switch-on).

Authoritative boundary: **Hostinger = website + Laravel + Hostinger MySQL (single source of truth)**; **Cloudflare R2 = private file bytes only**; separate private ClamAV service = scanning only. No D1, no Hyperdrive, no second application database, no website migration. See `HOSTINGER_CLOUDFLARE_FINAL_ARCHITECTURE.md`.

Changes in this final phase:
- `backend/.env.example` and `backend/.env.production.example` now contain **R2 placeholders only** (`R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT`, `R2_REGION`, `R2_ROOT`, `R2_URL`, `R2_USE_PATH_STYLE_ENDPOINT`, `AGENCY_DOCUMENTS_DISK=documents`). No values.
- `SecureFileStore::resolveDisk()` now **allowlists** `documents|r2`; a typo such as `public` falls back to the private local vault, so a configuration mistake cannot route agency bytes to an unintended disk. Regression test added.
- `SecureFileStore::response()` now catches storage exceptions and distinguishes missing object (410) from R2/local outage (503); no unhandled 500 and no false-success metadata.
- `AgencyStorageQuotaService::commitReservation()` now re-validates capacity and rejects expired/released/over-capacity reservations inside the metadata transaction; controllers then delete bytes + release. Concurrency protection strengthened, not weakened.
- Unit suite now **43 passed / 382 assertions** (was 27/340).

Unchanged requirements: private one-bucket R2, bucket-scoped Object Read & Write token, server-side secrets, `SecureFileStore` sole gateway, `CloudflareR2Storage` helper preserved, AES-256-GCM vault encryption, short-lived authorized downloads, tenant prefixes `agency/{id}/{documents,properties,images,videos}`, no permanent public URLs, `AGENCY_DOCUMENTS_DISK=r2` **only after** genuine `r2:smoke` pass.

Manual setup guide: `CLOUDFLARE_R2_SETUP_GUIDE.md`. Real R2 verification remains blocked.
