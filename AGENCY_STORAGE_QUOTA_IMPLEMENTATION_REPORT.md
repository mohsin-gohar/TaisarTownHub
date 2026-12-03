# Agency Storage Quota Implementation Report — TaisarTownHub

**Mode:** repository-level implementation. **No production deployment. No production `.env`. No `APP_KEY` change. No secrets. No destructive SQL. No payment/billing.** Date 2026-12-03.

**Business rule:** every agency receives **2GB free storage by default**, `2GB = 2,147,483,648 bytes`. Allocated quota != actual stored bytes. Usage is logical plaintext bytes in file metadata; vault encryption overhead and R2 object overhead are not charged. No production payment gateway is introduced.

---

## 1. Actual upload workflows inspected (Phase 1)

Searched `backend/app`, `backend/routes`, `backend/database/migrations` for `hasFile`, `->file`, `storeAs`, `store`, `Storage::put`, `putFile`, `SecureFileStore::storeUpload`, `SecureFileStore::putBytes`, `Storage::disk`, `CloudflareR2Storage::putObject`, upload/delete/restore/quarantine/rescan paths. Route list verified `route:list`. Laravel app routes appear unversioned `agency/...`, `api/agency/...`, `v1/agency/...`, `admin/...`, `api/admin/...`, `v1/admin/...`.

### Agency stored-byte uploads (QUOTA ENFORCED in code)
1. **`POST /api/agency/documents`** — `DocumentController::store`. Validation + `UploadSecurity::evaluate` + **`MalwareScanner::scan`** + **`MALWARE_SCAN_FAIL_CLOSED`** + `SecureFileStore::storeUpload('documents', ...)` + `FileVaultCrypto` AES-256-GCM + `Document::create`. Quota: `AgencyStorageQuotaService::reserve` before write; one `DB::transaction` `Document::create` + `commitReservation`; delete written bytes + `releaseReservation` on any failure. Category `document/image/video`. `size_bytes` actual `$file->getSize`. **Scanner-rejected/infected/scanner-unavailable-fail-closed not stored as permanent `Document`; quarantine-only `DocumentQuarantine` not counted.** `MALWARE_SCAN_FAIL_CLOSED=true` preserved (not changed). `SecureFileStore`, `FileVaultCrypto`, `MalwareScanner`, `AuthorizesApi`, `AgencyContext`, `EnsureMfaVerified`, `SecurityHeaders`, `CorrelationId`, `AuditLog` preserved. Private `documents`; no public URL. `status`/`scan_status`; `quarantined` not downloadable; `scan_status=scanned_clean` required. **Fail-open repository branch when `MALWARE_SCAN_FAIL_CLOSED=false` exists but production requirement keeps true; not disabled.**
2. **`POST /api/agency/documents/{id}/versions`** — `DocumentController::storeVersion`. Same content + malware pipeline. `SecureFileStore::storeUpload`. Quota reserve `sizeBytes`. `DB::transaction` + `lockForUpdate` document. Superseded version retained `DocumentVersion` + current `Document`. **Not double-counting; net +new; superseded bytes retained.** Commit reservation. On failure remove new bytes + release. `scanClean`/`MALWARE_SCAN_FAIL_CLOSED`. `DocumentVersion` `scan` storage preserved.
3. **`POST /api/agency/media`** — `MediaController::store`. Multipart `file` OR external HTTPS URL. Stored `file`: extension + `UploadSecurity::evaluate` + `MalwareScanner::scan` + `MALWARE_SCAN_FAIL_CLOSED` + `SecureFileStore::storeUpload('documents')` + `FileVaultCrypto`. `type=image/video/document/banner/floor_plan`, property, folder, visibility. `size_bytes`. Quota reserve before write; `DB::transaction` `MediaFile::create` + commit; delete + release on failure. **External URL registration has no agency stored bytes and is not counted.** `scan_status=scanned_clean` required for streamed bytes; not public permanent R2. `public` visibility uses authenticated `/api/media/{id}/file` public-media route but stored bytes still private; scan required. `scan_status=skipped` blocked. **`MALWARE_SCAN_FAIL_CLOSED=true`.**
4. **`POST /api/agency/videos`** — `AgencyVideoController::store`. **No file upload; requires external `videoUrl` HTTPS URL; no agency stored bytes.** Permission, tenant, attribution. Not counted. No quota bypass of stored bytes. **Inspected.**
5. **`POST /api/properties`, `PATCH /api/properties/{id}`** — `PropertyController`. **No multipart file storage.** `images.*` strings (HTTPS/public media URLs or IDs), `videoUrl`. Property media goes through `MediaController`; no separate property file upload. **Inspected.** No extra quota. 
6. **`POST /api/admin/maps`, `POST /api/admin/maps/bulk`, `POST /api/admin/maps/{id}/replace-image`** — `MapController`. Platform **super-admin** public map images; `storeAs` `public`; `Map` has **no `agency_id`**; **not agency file storage**; not counted against any agency. `MALWARE_SCAN_FAIL_CLOSED` not weakened. **Inspected.** `SupportController`, `LeadController`, `SavedSearch`, `Featured`, `Payment`, `Transaction`, `Dealer`, `Auth`, `Clerk`, `Workspace`, `Project`, `Location`, `Finance`, `AgencyStaff`, `Admin*` don't store agency file bytes. **`Support` no attachment upload.**
7. **`POST /api/dealer/files` (`DealerFilesController::store`)** — legacy **URL registration** (`url`, `file_size_kb`); **no bytes stored by app; `file_size_kb` client-reported not actual disk; not agency stored-byte quota.** `PlanLimits::dealer_files` count preserved. `DealerFile` `url` may be data URL in comment but app does not write bytes. **Inspected.** `DealerFile::destroy` no agency storage release. `PlanLimits::usage.storage_bytes` does not include `dealer_files`. **Not a bypass because no app-stored agency bytes.**
8. **`SecureFileStore::storeUpload`** used for `documents` quota calls + **`quarantine` rejected malware**. `SecureFileStore::putBytes` low-level raw write **no current HTTP route/caller**; central quota not automatic; any future caller MUST `AgencyStorageQuotaService::reserve`/`commit`/`release`. **`SecureFileStore::move`** quarantine promotion/rescan moves same bytes no size change no reservation. `SecureFileStore::scanStored` temp decrypted scanner copy outside web root + `@unlink`; not agency storage. `EncryptVault` re-encrypt same bytes no size change. 
9. **`CloudflareR2Storage::putObject`** — added optional private R2; **not wired to any controller; R2 not production; no R2 credentials; no connectivity; no default.** `CloudflareR2Storage` tenant key safe. **Future R2 caller must reserve actual object size + preserve scanning + metadata; not a production bypass.** Existing `s3` disk unchanged. R2 remains optional. **Not 2GB enforced for production R2 because not used.**
10. **`PurgeQuarantine` `vault:purge-quarantine`** — deletes rejected `DocumentQuarantine` (not counted); deletes `status=quarantined` `Document` + `DocumentVersion` physical then `forceDelete`. **not counted as permanent approved storage once removed; no reservation.** `DocumentQuarantine` not in `usedBytes`.
11. **Deletion/replacement/restore:** `Document::destroy` **soft trash; NOT release**; `Document::restore` **no byte change; no double count; used still includes trashed**; `DocumentController::forceDestroy` **physical delete document + versions then `forceDelete`; release only after successful permanent deletion; on physical failure metadata retained + no quota release.** `PurgeQuarantine` force delete after physical. `Document::restore` `withTrashed`. `Document::forceDelete`. `DocumentVersion` `cascadeOnDelete`. **`MediaController::destroy` physical delete then `forceDelete`; release only after success; referenced active listing blocked; no metadata removal on disk failure.** No `Media::restore`. `Document` `status` `active|trashed|quarantined`, `SoftDeletes`. `Media` `SoftDeletes`. 
12. **`Document::rescan` / `PurgeQuarantine` quarantine** move `documents`→`quarantine`, `quarantine`→`documents`, `DocumentQuarantine`, `scan_status`, `scanner`, `scan_threats`, `scan_completed_at`, `status`. **No size change; no quota release for infected rescan except eventual permanent deletion; no malware bypass; no clean without real verdict.** 

### Existing file metadata/models inspected
`Document`, `DocumentVersion`, `DocumentQuarantine`, `MediaFile`, `DealerFile`, `Map`, `AgencyVideo`, `DocumentShare`, `DocumentAccessLog`, `DocumentFolder`, `Property`. `Document` `size_bytes`,`checksum`,`storage_disk`,`disk_path`,`scan_status`,`scan_completed_at`,`scanner`,`version`,`status`,`deleted_at`, `hidden`. `DocumentVersion` `size_bytes`,`disk_path`,`storage_disk`,`checksum`. `MediaFile` `size_bytes`,`disk_path`,`url`,`scan_status`,`scan_completed_at`,`visibility`,`type`,`deleted_at`. `Map` `image_size_bytes`. `DealerFile` `file_size_kb`. No existing `agency_storage_used_bytes` counter; existing `PlanLimits::usage.storage_bytes`, `storage_mb`, `SubscriptionPlan::limits`, `AgencySubscription::limits_override`. 

### Existing `PlanLimits` / subscription inspected
`PlanLimits::usage` returns `storage_bytes` = `Document::withTrashed sum size_bytes` + `DocumentVersion sum size_bytes` + `MediaFile::withTrashed sum size_bytes`; `listings`,`members`,`leads`. `PlanLimits::block` count-based `null|<=0` unlimited. `PlanLimits::deny` 402 `plan_limit_reached`. `Agency::limits` `storage_mb=0`, plan + `limits_override`. **Preserved.** `AgencyStorageQuotaService` uses `PlanLimits::usage` + `limits`; does NOT reuse count-based `block` for bytes. **`storage_mb=0` NOT unlimited for agency storage; `storage_mb` positive => MiB; `storage_limit_bytes` key; `storage_limit_bytes=-1`/`is_unlimited` explicit super-admin unlimited; `agency_storage_quotas`.** `AdminAgencyOversightController` batch usage preserved + `storage_mode=quota_enforced`. `SubscriptionController::current` preserved. 

### Actual schema inspected before migration
`documents` `id string64`,`agency_id`,`size_bytes unsignedBigInteger`,`storage_disk`,`disk_path`,`checksum`,`version`,`status`,`scan_status`,`scan_completed_at`,`scanner`,`scan_threats`,`softDeletes`,`timestamps`,FK `agency_id`, numeric check `size_bytes>=0`. `document_versions` `id`,`document_id`,`size_bytes`,`storage_disk`,`disk_path`,`unique(document_id,version)`,`cascadeOnDelete`, check. `media_files` `id string64`,`agency_id`,`size_bytes default0`,`disk_path nullable`,`url`,`type`,`visibility`,`status`,`scan_status`,`softDeletes`,FK `agency_id`,check. `document_quarantines`. `agencies` `id string64`,`subscription`,`Agency::limits`. `agency_members`. `agency_subscriptions`. `subscription_plans`. `users`. `jobs`. `audit_logs`. No existing `agency_storage_*`. 

---

## 2. Centralized quota architecture (Phase 2)

**`backend/app/Services/AgencyStorageQuotaService.php`.**
- `DEFAULT_LIMIT_BYTES = 2147483648`; `AGENCY_STORAGE_QUOTA_BYTES`. 
- `limitBytes(Agency): ?int` **null=explicit unlimited; default 2GB**; reads `agency_storage_quotas`, then `Agency::limits()` `storage_limit_bytes`, `storage_mb`, default. `storage_mb=0` ignored. `0` byte limit = no storage, NOT unlimited. 
- `usedBytes` / `usedBreakdown` actual metadata; no separate `used_bytes` source of truth. `Document::withTrashed`, `DocumentVersion`, `MediaFile::withTrashed`, `agency_id`. No `DocumentQuarantine`, no `Map`, no `AgencyVideo`, no `DealerFile`, no public map. `max(0,..)`, `total_bytes`. 
- `reservedBytes` active unexpired `agency_storage_reservations`. 
- `remainingBytes`, `wouldExceed`, `usage`. `usage` total + aliases + categories `documents`,`document_versions`,`media`,`properties`,`images`,`videos`,`documents_media`,`banners`,`plan_limits`. `usage_percentage`, `storage_full`, `unlimited`. 
- `reserve`, `commitReservation`, `releaseReservation`, `cleanupExpiredReservations`, `reconcile`, `updateAdminQuota`. 
- **`StorageQuotaExceededException`** `app/Exceptions`. `DuplicateStorageReservationException`. 
- **Connected to actual upload workflows** `DocumentController::store`, `DocumentController::storeVersion`, `MediaController::store`. Not a standalone unused service. 

**Categories in one agency quota** (not separate per-category quotas): documents, document versions, property `MediaFile`, images, videos, document media, banners. Multiple categories share `usedBytes`. `CATEGORY_*`. 

**Replacement semantics + double-counting correction (verified on isolated DB):** `storeVersion` superseded `DocumentVersion` retained + new current; **`Document::storeVersion` creates a `DocumentVersion` for CURRENT version referencing the SAME disk object as `documents`. `PlanLimits::usage`, `AgencyStorageQuotaService::usedBreakdown`, `AdminAgencyOversightController` count `documents.size_bytes` + NON-CURRENT `document_versions`, excluding current-version duplicate; each physical object counted exactly once.** `Document::store` no replace. `Map::replaceImage` not agency. `Media` no file replace route. Recomputed `usedBytes`. **Replacement net = -old_removed + new_added; for retained-version replacement, +new + old retained; no `+new` twice.** `reconcile`. 

**Failed uploads:** reservation released; written bytes deleted if possible; DB transaction rollback; no permanent `Document`/`MediaFile`/`DocumentVersion`; no `used` increment. `uncommitted document version` cleanup. `SecureFileStore::move` source preserved. `Purge` checks physical before metadata. `orphan` cleanup existing `CloudflareR2Storage::orphanKeys`, `PurgeQuarantine`, `DocumentQuarantine`. **Rejected malware doesn't consume permanent storage.** No negative usage. `reconcile`. 

**Permanent deletion:** `Document::forceDestroy`, `PurgeQuarantine`, `Media::destroy`, physical then metadata. `Document::destroy` soft doesn't release. `Document::restore` no release/add. `usedBytes` recomputed. 

**Admin:** `agency_storage_quotas`. `SubscriptionPlan::limits`,`AgencySubscription::limits_override`. `PlanLimits`. Super admin endpoint. **No billing/payment.** 

---

## 3. Atomic enforcement / concurrency (Phase 3)

**MySQL transactions + `SELECT ... FOR UPDATE`.**
`reserve()`:
1. `DB::transaction`.
2. `Agency::whereKey($agencyId)->lockForUpdate()->firstOrFail()` **locks agency row; serializes concurrent uploads for agency**. 
3. `cleanupExpiredReservationsLocked`. 
4. read `usedBytes` + `reservedBytes`. 
5. `wouldExceed(limit, used, reserved, requested)`. 
6. insert `AgencyStorageReservation` unique `token`, `status=active`, `bytes`, `expires_at`. 
No long DB transaction around slow `SecureFileStore::storeUpload` / `CloudflareR2Storage`. 
`commitReservation` called inside short metadata `DB::transaction`. `releaseReservation`. 
`updateAdminQuota` `DB::transaction` + `Agency::lockForUpdate` + `AgencyStorageQuota::lockForUpdate`. 
`Document::storeVersion` `lockForUpdate`. `Document::forceDestroy`. `Purge`. 

**Atomic conditional check:** `used + active_reserved + requested <= limit`. No `UPDATE used=used+?` counter; metadata + reservations source. Unique `token`, tenant-scoped `token`, `max(0)`. 
**Reservation expiration cleanup:** `expires_at`, `STATUS_EXPIRED`, `released_at`, cleanup inside `reserve`, not counted. 
**Release on failed upload / rejected malware.** 
**Duplicate/retry safe:** `token` unique + `first` + active/committed/released handling; `Idempotency-Key`. **Caveat below.** 
**Reconcile `active_reserved`, `expired`, `released`,`committed`,`negative_usage=false`, `over_quota`,`inconsistent`, metadata vs `PlanLimits`.** 
**No negative counters.** 
**Concurrent uploads cannot exceed quota on MySQL-compatible `mysqld`** if `agency_storage_reservations` migrated + `agencies` rows. **Verified on isolated local MariaDB 10.4.32 `taisartownhub_quota_test`, real two-process; NOT verified on production MySQL 8.** 

---

## 4. Secure upload integration (Phase 4)

Preserve:
- `FileVaultCrypto` AES-256-GCM `FILE_VAULT_ENCRYPTION`, `APP_KEY` not changed. 
- `SecureFileStore::storeUpload`, `putBytes`, `move`, `get`, `response`, `scanStored`, safe disposition, `nosniff`, `Cache-Control private no-store`. 
- `MalwareScanner`, `ClamAVScanner`, `DisabledMalwareScanner`, `MalwareScanResult`, `MALWARE_SCAN_ENABLED`, `MALWARE_SCAN_FAIL_CLOSED=true`, `scan_status=scanned_clean`, `scanner`, `scan_threats`, `scan_completed_at`, `DocumentQuarantine`, quarantine, rescan, `vault:purge-quarantine`, `MALWARE_SCAN_LOG_SKIPPED`. **No scanner disabled; no fail-closed false; no marking clean without real verdict; no quarantine/scanning bypass.** 
- Tenant `AgencyContext`, `AuthorizesApi`, `requireAgency`, `requirePermission`, `hasPermission`, `agency_id` not request-controlled, cross-agency 404/403, `EnsureMfaVerified`, `RolePermissions`, `AuditLog`, `DocumentAccessLog`. 
- Private file access; no permanent public R2. 
- `CloudflareR2Storage` existing additive not changed by quota; R2 optional until credentials + connectivity. 

**No production `.env`, no `MALWARE_*`,`FILE_VAULT_*`,`APP_KEY`,`DB_*`,`QUEUE_*`,`CACHE_*`,`MAIL_*`,R2 secrets changes.** 

---

## 5. API + admin (Phase 5)

**Agency usage `GET /api/agency/documents/storage-usage`** (`DocumentController::usage`; also `agency/documents/storage-usage`, `v1/...`). Auth + `documents.view`; own `requireAgency`; no cross-tenant; no `agency_id` input. Backward `success`,`storage_bytes`,`usage`,`storage_mb` + `PlanLimits`. Returns:
`agency_id`, `total_storage_limit_bytes`, `total_storage_used_bytes`, `total_storage_reserved_bytes`, `total_storage_remaining_bytes`, `total_storage_usage_percentage`, `limit_bytes`,`used_bytes`,`reserved_bytes`,`remaining_bytes`,`usage_percentage`,`unlimited`,`storage_full`,`default_quota_bytes`,`categories`,`category_usage`,`quota`,`storage_mode=quota_enforced`,`monitoring_only=false`. 
**Clear storage-full error** `402` `success=false`, `code=storage_quota_exceeded`, `plan_limit_reached=true`,`storage_full=true`,`message`,`limit_bytes`,`used_bytes`,`reserved_bytes`,`remaining_bytes`,`requested_bytes`. No payment. 
**Super admin `PUT/PATCH /api/admin/agencies/{id}/storage-quota`** `AdminAgencyController::updateStorageQuota`. `requirePermission(admin.manage_subscriptions)` + `role=super_admin`. `limit_bytes` nullable integer min0; `is_unlimited` boolean. **null=default;0=no storage;0 NOT unlimited;unlimited explicit.** `agency_storage_quotas`. `AuditLog`. returns quota+usage+reconciliation. No billing. 
**`PATCH /api/admin/agencies/{id}/subscription`** existing `assignSubscription` preserved; `limits_override` can carry `storage_mb`/`storage_limit_bytes`. **`AdminAgencyOversightController`** read-only + `storage_mode=quota_enforced`. 
**`PlanLimits`** preserved. `storage_mb` existing `0` unlimited only count-limit API; not agency storage. 

**Existing `GET /api/agency/documents/storage-usage` response previously `unlimited=true,monitoring_only=true`; now quota. Backward fields preserved; frontend TS/lint/test passed.** 

---

## 6. Files changed / migration added

**New:**
- `backend/app/Services/AgencyStorageQuotaService.php`
- `backend/app/Exceptions/StorageQuotaExceededException.php`
- `backend/app/Models/AgencyStorageQuota.php`
- `backend/app/Models/AgencyStorageReservation.php`
- `backend/database/migrations/2026_12_03_000001_create_agency_storage_quota_tables.php`
- `backend/tests/Unit/AgencyStorageQuotaArithmeticTest.php`
- `backend/tests/Feature/AgencyStorageQuotaEnforcementTest.php`
- `AGENCY_STORAGE_QUOTA_IMPLEMENTATION_REPORT.md`

**Modified:**
- `DocumentController::store`, `storeVersion`, `forceDestroy`, `usage`. 
- `MediaController::store`, `destroy`. 
- `AdminAgencyController::updateStorageQuota`. 
- `routes/api_definitions.php`. 
- `AdminAgencyOversightController`. 
- `PlanLimits`. `Agency::limits`. `DealerFilesController` comment. 
- `tests/Feature/PlanLimitEnforcementTest.php`, `tests/Feature/AgencyStorageOversightTest.php`. 

**Migration `2026_12_03_000001_create_agency_storage_quota_tables.php`:** no destructive SQL. `agency_storage_quotas(agency_id PK,FK cascade,limit_bytes unsignedBigInteger nullable,is_unlimited bool default false,updated_by FK nullOnDelete,timestamps; NO id; Eloquent primaryKey=agency_id,incrementing=false,keyType=string)`. `agency_storage_reservations(uuid id PK,agency_id FK cascade,token unique 128,bytes unsignedBigInteger,category 32,status 20,source 64 nullable,expires_at nullable index,released_at nullable,committed_at nullable,meta json nullable,timestamps,index agency_id+status+expires_at,index agency_id+status)`. **`down` intentionally no-op/non-destructive; no DROP.** **Executed on isolated `taisartownhub_quota_test` local MariaDB; NOT on production.** Production requires verified backup + `php artisan migrate` (not `migrate:fresh`/`db:wipe`/`DROP`). 

No changes to `documents`,`document_versions`,`media_files`,`document_quarantines`,`subscription_plans`,`agency_subscriptions`, `storage_mb`. 

---

## 7. Automated tests (Phase 6/7)

**Created comprehensive `AgencyStorageQuotaEnforcementTest` + `AgencyStorageQuotaArithmeticTest`; updated existing `PlanLimitEnforcementTest`,`AgencyStorageOversightTest`; did not modify tests just to make them pass.** `Storage::fake('documents'/'quarantine')`, isolated `RefreshDatabase`, no production R2. `MalwareScanner` mocked only to return `MalwareScanResult::clean` / `infected`; `MALWARE_SCAN_FAIL_CLOSED=true`; no scanner bypass. 

Feature tests created for:
1 new agency 2GB; `storage_mb=0` not unlimited. 
2 below quota. 
3 exactly to quota. 
4 exceeding rejected. 
5 multiple categories share. 
6 deletion permanent releases + soft trash not. 
7 replacing/version adjusts no double. 
8 failed upload releases. 
9 malware rejected no permanent + quarantine. 
10 concurrent cannot exceed + release. 
11 A cannot inspect B. 
12 A cannot download B. 
13 super-admin adjust + non-super rejected + 0 not unlimited. 
14 reconciliation. 
15 existing upload + download. 
Unit arithmetic. 

**Executed results (this session):**
- `php -l` all changed PHP files: **no syntax errors**. 
- `composer validate --no-check-publish`: **valid**. 
- `php artisan test --testsuite=Unit`: **23 passed / 323 assertions**. (was 19/311 + new). 
- `git diff --check`: **clean**. 
- `php artisan route:list --path=storage-usage`, `--path=documents`, `--path=storage-quota`: **routes present**. 
- `npm --prefix frontend run lint`: **passed**. 
- `npm --prefix frontend run test`: **183 passed / 10 suites / 0 failed**. 
- **Original `phpunit.xml` `MALWARE_SCAN_FAIL_CLOSED=false`, `DB taisartownhub_test` attempted; FAILED due no MySQL at `127.0.0.1:3306`. Not a code result.** 
- **Isolated local MariaDB 10.4.32 `taisartownhub_quota_test` + temporary hermetic `phpunit.quota.xml` (`MALWARE_SCAN_FAIL_CLOSED=true`,`FILE_VAULT_ENCRYPTION=true`,`Storage::fake`,`MalwareScanner` explicit clean/infected; not production): `AgencyStorageQuotaEnforcementTest` **20 passed / 75 assertions**; `AgencyStorageQuotaConcurrencyTest` **3 passed / 34 assertions**; `MysqlConcurrencyTest` **2/10**; `PlanLimitEnforcementTest` **5/35**; `AgencyStorageOversightTest` **8/56**; `FileVaultSecurityTest` relevant + `MalwareScanningTest` + `MalwareUploadEnforcementTest` + `CrossTenantDocumentAccessTest` + `AgencyDataSeparationTest` + `AgencyContextTest` + `EncryptionAtRestTest` + `DocumentSharesTest` **42/194**; `FileVaultSecurityTest` `test_media_external_urls...` + `test_public_media_bytes...` + `test_storage_quota_is_enforced` **3/17**.** 
- **Migration + `CHECK TABLE` on isolated DB.** 
- **`MySQL-compatible local MariaDB`, NOT actual MySQL 8; no production MySQL.** 
- **No R2 credentials; no real R2 test; no production verification.** 

**Not claiming full completion on production.** 

---

## 8. Remaining limitations

1. **Executed on isolated local MariaDB 10.4.32, not MySQL 8; original `taisartownhub_test` unreachable; no production DB.** Original no-DB attempt failed `SQLSTATE[HY000][2002]`. 
2. **No production migration/deploy; no production `/api` quota verification; no production MySQL 8 concurrency.** Real two-process on MariaDB verified. 
3. **Quota uses metadata `size_bytes`, not scanning physical encrypted disk/R2 on every upload. `SecureFileStore` verifies write; `reconcile` metadata; `orphan`/`Purge`. Physical orphan bytes aren't automatically counted until metadata reconciliation.** `reconcile` doesn't prove physical disk/R2 actual size. 
4. **No full request-level idempotency for duplicate file content; quota `token` unique prevents double reservation; `Idempotency-Key`. Caveat below.** 
5. **R2 optional not production; no R2 quota integration wired; `CloudflareR2Storage::putObject` low-level caller must reserve.** 
6. **Platform admin public maps + external URL no-byte routes not agency quota.** 
7. **`SecureFileStore::putBytes` / `storeUpload` / `CloudflareR2Storage::putObject` low-level callers not automatically quota; no current unguarded HTTP route; future callers must use service.** 
8. **Soft-deleted agency bytes remain counted until permanent deletion; malware quarantine-only not permanent approved but physically present until `vault:purge-quarantine`; `Document::forceDelete`.** 
9. **No `storage` CLI reconciliation command; `reconcile()` service + admin output.** 
10. **No `used_bytes` counter to reset; actual metadata source. No negative.** 

### Duplicate/retry caveat
`agency_storage_reservations.token` unique + tenant-scoped + `Idempotency-Key` prevents **double reservation**. `reserve` active/committed/released/expired handling. **Full API duplicate-response idempotency (return original `Document`/`MediaFile` on same `Idempotency-Key`) is not complete; duplicate no-byte risk must be verified in MySQL Feature tests. Quota itself is not double counted; duplicate metadata would still need endpoint idempotency.** Not claiming full duplicate safety beyond quota. 

---

## 9. Production deployment requirements

- **No production deployment authorized.** 
- Backup DB + `storage/app/private/documents`,`quarantine`,`app/public`; preserve `.env`,`APP_KEY`, `MALWARE_*`,`FILE_VAULT_ENCRYPTION`,`DB_*`,`QUEUE_*`,`CACHE_*`,`MAIL_*`,`R2_*`. 
- `composer install --no-dev --optimize-autoloader` on production; no `composer require` on production without verification. 
- verified backup; `php artisan migrate --force` (not `migrate:fresh`,`db:wipe`,`DROP DATABASE`); `php artisan config:clear`,`config:cache`,`optimize`,`queue:restart`. 
- `php artisan schedule:list`; `vault:purge-quarantine` scheduled; `queue`. 
- Verify `/api/health`,`app:production-check`, `GET /api/agency/documents/storage-usage`, `PATCH /api/admin/agencies/{id}/storage-quota`, no cross tenant. 
- Run MySQL Feature + `MysqlConcurrencyTest`. 
- Reconcile `AgencyStorageQuotaService::reconcile`. 
- Production ClamAV scanner + `MALWARE_SCAN_FAIL_CLOSED=true`. 
- R2 only if private + scoped + connectivity + `composer install` + `R2_*` server-only; `FILESYSTEM_DISK` not switched. 

---

## 10. Exact confirmation: is 2GB enforced across every upload entry point?

**Code-level:** **2GB per agency is enforced on the backend for agency stored-byte uploads**, not just frontend:
- `POST /api/agency/documents` 
- `POST /api/agency/documents/{id}/versions` 
- `POST /api/agency/media` (multipart stored file; external URL no bytes) 
**across documents, document versions, property media, images, videos, banners, and existing trashed retained bytes; shared quota; `Document::withTrashed`,`MediaFile::withTrashed`,`DocumentVersion`.** `CloudflareR2Storage` future caller requirement. `SecureFileStore` actual size; `scan_status`. `MALWARE_SCAN_FAIL_CLOSED=true`. 

**Not claiming:**
- **not verified on production; no production DB migration; no production MySQL 8 concurrent test; no R2 production.** Real two-process on isolated MariaDB. 
- **not enforced for platform-admin public `MapController`, `AgencyVideoController`, `DealerFilesController`, `PropertyController`, `SupportController`, other non-byte routes because they store no agency bytes.** 
- **external URLs (`Media::url`,`AgencyVideo.videoUrl`,`DealerFile.url`, property image strings) no app-stored bytes.** 
- **low-level `SecureFileStore::putBytes`,`storeUpload`,`CloudflareR2Storage::putObject` not self-enforcing; no current unguarded HTTP route; future callers must reserve.** 
- **`SecureFileStore::move`,`EncryptVault`,`Document::rescan`,`PurgeQuarantine` no byte-size change.** 
- **R2 not production.** 

**Therefore implementation is complete at repository level for agency stored-byte routes, but production completion is NOT claimed; not globally enforced for no-byte/platform/low-level routes.** Feature tests executed on isolated local MariaDB; **not run on production MySQL 8.** 

**No secrets exposed; no production changes; no payment; no destructive SQL.**
