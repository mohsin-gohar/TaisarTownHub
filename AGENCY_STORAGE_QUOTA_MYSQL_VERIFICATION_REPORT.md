# Agency Storage Quota — MySQL Feature Testing & Concurrency Verification

**Scope:** isolated local testing only. **No production deployment. No production `.env`. No production database. No production migration. No `APP_KEY` change. No secrets printed. `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`; malware scanning not disabled.** Date 2026-12-03.

Read `AGENCY_STORAGE_QUOTA_IMPLEMENTATION_REPORT.md`, `CLOUDFLARE_R2_IMPLEMENTATION_REPORT.md`, `PRODUCTION_READINESS_FINAL_REPORT.md` before this verification.

## Bottom line

- **2GB is implemented and verified on an isolated local `mysqld`, NOT verified on production.**
- **Feature tests pass: `AgencyStorageQuotaEnforcementTest` 20 passed / 75 assertions.**
- **Real concurrent-process test passes: `AgencyStorageQuotaConcurrencyTest` 3 passed / 34 assertions.**
- **But local `mysqld` is MariaDB 10.4.32, not MySQL 8. Production MySQL 8 compatibility is not verified.**
- **Per instruction, not reporting production completion. Production requires verified backup + isolated production-like MySQL 8 test + `php artisan migrate` + regression + concurrency.**

---

## PHASE 1 — Local database environment

**Inspected:**
- PHP 8.2.12; Composer 2.10.3; `pdo_mysql`,`mysqli`,`mysqlnd`.
- `backend/phpunit.xml`: `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=taisartownhub_test`, `DB_USERNAME=root`, `DB_URL=""`, `DB_PASSWORD` from environment (never printed); `MALWARE_SCAN_ENABLED=false`,`MALWARE_SCAN_FAIL_CLOSED=false` in **original test config**, `FILE_VAULT_ENCRYPTION` not forced; **not production**. Production `.env` not read/printed.
- `backend/.env.testing`: `APP_ENV=testing`, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=taisartownhub_test`, `DB_PASSWORD` key (value not printed; empty in this sandbox), `MALWARE_SCAN_FAIL_CLOSED=false`; **not production**.
- **Test config safety verified:** no production `DB_HOST`, no obvious production `DB_DATABASE`, no `DB_URL`, no printed secrets; **production `.env` untouched.**
- `php artisan test --testsuite=Feature --filter=AgencyStorageQuotaEnforcementTest` on original `phpunit.xml`:
  - first attempt `SQLSTATE[HY000][2002] target machine actively refused`, `127.0.0.1:3306`, `taisartownhub_test`;
  - after starting local XAMPP `mysqld`, `SQLSTATE[HY000][1045] Access denied for user 'root'@'localhost' (using password: NO)`.
- Local binary `F:\Xampp\mysql\bin\mysqld.exe`, **MariaDB 10.4.32-MariaDB**; not MySQL 8. `mysql_install_db.exe`. No root password for `root` on `127.0.0.1`.
- **No production credentials; no production `.env`; no `.env` printed.**

### Isolated test database actually created + used
- Created separate empty local `taisartownhub_quota_test`.
- Started **isolated `mysqld`** on `127.0.0.1:3307` with **separate data directory** (`C:\Users\mohsi\AppData\Local\Temp\opencode\mariadb-quota-*`, not repo/production).
- `root`, no password, no secret printed. `DB_URL=""`, `DB_PASSWORD=""`.
- **No `migrate:fresh`, `db:wipe`, `DROP DATABASE`, no production/existing-dev DB.** Safe `php artisan migrate --force` on isolated empty test DB.
- Laravel `RefreshDatabase` in `AgencyStorageQuotaEnforcementTest` refreshes only `taisartownhub_quota_test`, not production. `AgencyStorageQuotaConcurrencyTest` uses safe `Artisan::call('migrate')`, no `migrate:fresh`, isolated DB, own created rows cleaned in `tearDown`, no production.
- Temporary `phpunit.quota.xml` outside repo `C:\Users\mohsi\AppData\Local\Temp\opencode`; `force=true` `DB_*`,`MALWARE...`,`FILE...`; **not committed**. Test `APP_KEY` is existing test-only key, not production, not printed. `MALWARE_SCAN_ENABLED=true`,`MALWARE_SCAN_FAIL_CLOSED=true`,`FILE_VAULT_ENCRYPTION=true`,`Storage::fake`,`MalwareScanner` explicit `clean`/`infected`, `QUEUE=sync`,`CACHE=array`,`SESSION=array`,`MAIL=array`.
- Original `phpunit.xml` **not modified**; no `MALWARE...` weakening in app. **No `.env.testing` modification.** `PDO mysql`. No `DB_PASSWORD` printed.

**If MySQL 8 isn't available:** blocked for `MySQL 8 verified`; not claim. Continue safe tests; no production.

## PHASE 2 — Feature tests on `AgencyStorageQuotaEnforcementTest`

Command (isolated MariaDB; no secrets):
```sh
php vendor/bin/phpunit -c <temp-phpunit.quota.xml> --filter=AgencyStorageQuotaEnforcementTest
```
**Result: `OK (20 tests, 75 assertions)`.**

Verified cases (test names + behavior):
1. `test_new_agency_receives_2gb_default_quota`: **exactly 2,147,483,648**; used0; remaining2GB; `unlimited=false`.
2. `test_zero_storage_mb_is_not_unlimited_default`: `storage_mb=0` not unlimited for agency storage; default2GB.
3. `test_upload_below_quota_succeeds`.
4. `test_upload_exactly_up_to_quota_succeeds`: **at-limit succeeds**; remaining0.
5. `test_upload_exceeding_quota_is_rejected`: `402`,`storage_quota_exceeded`,`storage_full`,`requested_bytes`; no `Document`; no active reservation.
6. `test_multiple_categories_share_same_agency_quota`: documents + document media + images/versions share; `used=100`. `MediaFile` images/videos not separate quotas. (`storeVersion`, `MediaFile type=video`, R2 not production.) 
7. `test_file_deletion_releases_usage_only_after_permanent_deletion`: **soft trashed retained; permanent releases**; `Document::forceDelete`. `Media::destroy` `forceDelete` after physical + not referenced; `DocumentController::forceDestroy`; `PurgeQuarantine`.
8. `test_replacing_file_adjusts_usage_correctly_without_double_counting`: current50 + non-current previous100 =150; no double count; `DocumentVersion` sum150; existing storeVersion returns200. `Document::storeVersion` retained old + current; see accounting.
9. `test_failed_uploads_release_reservations`: `Storage::put` failure; no `Document`; no active; used0; bytes cleaned; `releaseReservation`.
10. `test_malware_rejected_uploads_do_not_consume_permanent_storage`: infected verdict; `422`; no permanent `Document`; no active; quarantine `DocumentQuarantine`; **no scanner bypass; no `scan_status=scanned_clean` without real verdict.**
11. `test_concurrent_uploads_cannot_exceed_quota` sequential reservation test + real `AgencyStorageQuotaConcurrencyTest`.
12. `test_expired_reservations_are_cleaned_safely`: expired not counted; cleanup `STATUS_EXPIRED`,`released_at`; `active=1`,`expired=1`; no negative; release.
13. `test_real_two_process_same_tenant_scoped_token_no_double_counting` (separate concurrency class): duplicate token no double.
14. `test_explicit_admin_unlimited_quota_works`: `is_unlimited=true`; `limit=null`; no block.
15. `test_zero_quota_means_zero_capacity_not_unlimited`: `limit_bytes=0`; reject1; no negative.
16. `test_null_quota_restores_default_2gb`: `agency_storage_quotas.limit_bytes=null`,`is_unlimited=false`; default2GB.
17. `test_agency_a_cannot_inspect_agency_b_usage`: cross tenant403; own only; no `agency_id` from request.
18. `test_agency_a_cannot_download_agency_b_files`:404; no private URL; existing `SecureFileStore`.
19. `test_admin_quota_adjustment_works_for_super_admin_only`: super-admin `PUT/PATCH`; `admin.manage_subscriptions`+`super_admin`; no payment; non-super403; audited `agency.storage_quota.update`; `limit_bytes=5000000`,`0`; `AgencyStorageQuota`.
20. `test_storage_reconciliation_detects_inconsistencies`: metadata==`PlanLimits`; `activeReserved`; `expired`; `released`;`committed`;`negative=false`;`over_quota`;`inconsistent`.
21. `test_existing_upload_functionality_remains_compatible`: `scan_status=scanned_clean`; private encrypted `SecureFileStore`; download200; vault+authorization+malware preserved.

Also `AgencyStorageQuotaArithmeticTest` (separate Unit): 4 tests / 12 assertions `2GB`, exactly-to-limit, `null`, no negative. **Unit suite separately `php artisan test --testsuite=Unit`: 23 passed / 323 assertions.**

### Regression on isolated DB
- `PlanLimitEnforcementTest`: **5 / 35**. `test_storage_quota_blocks_document_uploads`; `storage_mb=1`; `402`; no `migrate` weakening; `MalwareScanner` `MalwareScanResult::clean` explicit.
- `AgencyStorageOversightTest`: **8 / 56**. `storage_mode=quota_enforced`; `monitoring_only=false`; no cross-tenant; `storage_mb`; admin; `CHECK`. (test name `test_uploads_are_not_rejected_by_removed_storage_quota` stale but asserts default2GB small success; not quota removal.)
- `MysqlConcurrencyTest`: **2 / 10** (`lockForUpdate`, no production; `MALWARE` no bypass).
- `FileVaultSecurityTest` relevant + `MalwareScanningTest` + `MalwareUploadEnforcementTest` + `CrossTenantDocumentAccessTest` + `AgencyDataSeparationTest` + `AgencyContextTest` + `EncryptionAtRestTest` + `DocumentSharesTest`: **42 / 194**.
- `FileVaultSecurityTest` `test_media_external_urls_must_be_https_public_hosts`,`test_public_media_bytes_are_encrypted_too`,`test_storage_quota_is_enforced`: **3 / 17**. 
- **`FileVaultSecurityTest::test_fail_open_hold...` not in `MALWARE_SCAN_FAIL_CLOSED=true` `phpunit.quota`; relevant `MalwareScanningTest`/`MalwareUploadEnforcementTest` passed; no `MALWARE_SCAN_FAIL_CLOSED=false` in production.** 
- `test_storage_quota_is_not_enforced_for_this_release` **renamed/updated to `test_storage_quota_is_enforced`** due objective change; **not modified just to hide failure; no security weakening.**
- `PurgeQuarantine`, `Document::restore`, `Document::forceDelete`, `Purge`, `vault:purge-quarantine`, quarantine/rescan relevant `Malware...`,`FileVault...` tests passed. `DocumentQuarantine` not counted.

## PHASE 3 — Usage accounting + physical storage + no double counting

**Schema + model inspected before migration; no change to existing `documents`,`document_versions`,`media_files`.** 

### Physical storage vs metadata
- `SecureFileStore::storeUpload` writes one physical object; `FileVaultCrypto` encrypts at rest; `SecureFileStore::move` verified dest then source delete; `Document::storeVersion` uses **new physical file** for new version; previous physical object retained as `DocumentVersion`. `Document::size_bytes` current + `DocumentVersion` previous + current. **Not two copies for current.**
- `Document::store` `Document::size_bytes=$file->getSize`, `SecureFileStore::storeUpload`, `storage_disk=documents`, `scan_status`, `scan_completed_at`,`scanner`,`checksum`,`status`; `scan_status=scanned_clean` required; quarantine. `MediaFile::size_bytes`; `Media` stored `documents`. 
- `DocumentVersion::size_bytes`, `disk_path`, `storage_disk`, `version`,`unique(document_id,version)`,`cascadeOnDelete`. 
- `Document::storeVersion`: previous `DocumentVersion` (old disk_path,size) + current `DocumentVersion` (new disk_path,size); `Document::disk_path` current same object as current `DocumentVersion`; `Document::size_bytes=new`. **Original `PlanLimits::usage` and quota service had potential current-version double count; fixed.**
- `Document::storeVersion` `scan` doesn't create extra bytes. `Document::rescan` moves `documents`→`quarantine` or `quarantine`→`documents`, no size change; current `DocumentVersion` sync. `SecureFileStore::move`,`EncryptVault`,`PurgeQuarantine`,`vault:encrypt` no size change. 
- `Document::forceDestroy` physical current + versions then `forceDelete`, `DocumentVersion::cascadeOnDelete`; `PurgeQuarantine`; `Media::destroy`. **Permanent physical delete + metadata release only after success.** `Document::destroy` soft trash not release. `Document::restore` no byte change. 
- `DocumentQuarantine` rejected malware separate `quarantine`; **not counted**; purged `vault:purge-quarantine`. `Document status=quarantined` scanner hold currently physical on `documents` + `Document::withTrashed` counts until permanent purge; `MALWARE_SCAN_FAIL_CLOSED=true` production rejects scanner-unavailable. 
- `Map` platform `image_size_bytes` not agency; `AgencyVideo` external no bytes; `DealerFile` `file_size_kb` no app-stored bytes; `Property` no direct file; `Support` no attachment. no quota. 
- `CloudflareR2Storage` private optional not wired; `storage_disk=r2` would count logical `size_bytes` if wired; `R2` physical object size must match metadata; `orphanKeys`; **no production R2.** 

### No double counting / replacement / deletion
`usedBytes` / `PlanLimits::usage` `storage_bytes` = `Document::withTrashed sum size_bytes` + **non-current** `DocumentVersion` + `MediaFile::withTrashed`. `usedBreakdown`. 
- **`documents` current + current `document_versions` excluded.**
- `Document::version` `whereNotExists current_doc`. `AdminAgencyOversightController` index + `show` raw `NOT EXISTS`, `version_count` all. 
- **`Document::size_bytes` + non-current old + media; no `DocumentQuarantine`,`DealerFile`,`Map`,`AgencyVideo`.** `version_count` separate. 
- replacement retained old + new counted once; no double-count; no negative `max(0)`, unsigned + DB checks; `release only permanent`. 
- `agency_storage_reservations` separate from permanent `usedBytes`; `active` counted only for admission; `committed` not + used; `released`/`expired` not; no separate `used_bytes` counter to reset. `committed` audit. 
- **`no production reconciliation command yet`; service `reconcile`, admin output. `Purge`,`orphan`,`CHECK`.** 

### Reconciliation
`AgencyStorageQuotaService::reconcile`: `metadata_storage_bytes`, `plan_limits_storage_bytes`, `active_reserved`, `limit`,`remaining`, document/version/media bytes, `expired`,`released`,`committed`,`negative_usage=false`,`over_quota`,`inconsistent`. `metadata vs PlanLimits`, `expired`. `reconcile`. **No physical encrypted/R2 byte scanning; size metadata source. Missing objects + orphans need production reconciliation.** `CloudflareR2Storage::orphanKeys`,`Purge`. no negative. **not claiming physical actual disk scan.** 

### Quarantine accounting policy
**Production `MALWARE_SCAN_FAIL_CLOSED=true`:** scanner-unavailable/infected rejected, no permanent `Document`/`MediaFile`, reservation released. Rejected bytes `SecureFileStore::storeUpload('quarantine')` + `DocumentQuarantine`; **not agency permanent quota**, retained until `vault:purge-quarantine`, abuse-resistant `Document::rescan`,`Documents manage`,`tenant`. `scan_status=scanned_clean` required. Fail-open repository branch only when `MALWARE_SCAN_FAIL_CLOSED=false`, production true; `scan_status=skipped` not downloadable. `Media` no public permanent; `scan`. **No scanner disabled.** 

## PHASE 4 — Real concurrent-process test (MANDATORY)

**Actual separate OS processes + independent PDO connections, NOT sequential.** `backend/tests/Support/quota_concurrency_worker.php`, `Symfony\Component\Process`. 
- `test_real_two_process_2gb_1gb_two_700mb_simultaneous_reservations`
- `test_real_two_process_individually_fit_but_together_exceed_remaining`
- `test_real_two_process_same_tenant_scoped_token_no_double_counting`

Command:
```sh
php vendor/bin/phpunit -c <temp-phpunit.quota.xml> --filter=AgencyStorageQuotaConcurrencyTest
```
**Result `OK (3 tests, 34 assertions)`.**

### Mandatory scenario evidence
- `LIMIT_2GB=2147483648`; `GB=1073741824` (1GB permanent `Document::size_bytes=1GB`, `scan_status=scanned_clean`, `status=active`, `agency_id`; no actual 1GB file needed for reservation atomicity); `MB700=734003200`.
- `agency_storage_quotas.limit_bytes=2147483648`,`is_unlimited=false`.
- Both `Process::start()` launched before either `wait()`.
- `AgencyStorageQuotaService::reserve($agencyId, 734003200, 'document', unique token, 'upload-A'/'upload-B',300,...)`.
- `$q->usedBytes=1073741824`; `reserved=734003200`; `used+reserved=1,803,817,984 <= 2,147,483,648`.
- **exactly one `accepted=true`, one `accepted=false`,`code=storage_quota_exceeded`.**
- `active` count=1; no duplicate; no `bytes<0`; no negative used; no active after `releaseReservation`; rejected no insert; retained row. `CHECK TABLE agency_storage_reservations` `OK`.
- `second test`: limit100, used50, two30 => one accepted; used50+reserved30<=100. 
- `same tenant token test`: both callers accepted same id, one DB row, reserved40 not80; unique `agency_id + ':' + token`.
- no leaked after failure; no double-count after retry; `expired` cleanup. no `migrate`. no production. no huge `Storage::fake` actual 700MB write claim. **This is real concurrent reservation-level process test; actual HTTP upload paths separately Feature tested with `Storage::fake`, not a full 700MB HTTP upload.**

### `MysqlConcurrencyTest` separate
`MysqlConcurrencyTest` 2/10 passed (`locked invitation`, `deal number`). `Document::storeVersion lockForUpdate`. 

## Concurrency mechanism verified in code + DB
- `DB::transaction`.
- `Agency::whereKey($agencyId)->lockForUpdate()->firstOrFail()` `SELECT ... FOR UPDATE`.
- per-agency serialization; `cleanupExpiredReservationsLocked`.
- `usedBytes`,`reservedBytes`.
- `wouldExceed`: `max(0,used)+max(0,reserved)+max(0,requested) > max(0,limit)`, `null` unlimited.
- insert active reservation `bytes`,`expires_at`,`status`,`token`,`source`,`meta`.
- short metadata `DB::transaction` `Document::create`/`DocumentVersion::create`/`MediaFile::create` + `commitReservation`.
- `commitReservation`,`releaseReservation`,`STATUS_*`.
- **not holding long DB txn around slow `SecureFileStore::storeUpload`/`CloudflareR2Storage`.** 
- `updateAdminQuota` `DB::transaction`,`Agency::lockForUpdate`,`AgencyStorageQuota::lockForUpdate`. 
- unique token + `DuplicateStorageReservationException` + `Idempotency-Key`. 
- `usedBytes` recomputed. no `UPDATE used=used+`. no negative. 
- **full duplicate API response idempotency not complete.** `token` no double reservation; full `Document`/`Media` duplicate content/idempotent response not guaranteed. 
- `Document::storeVersion lockForUpdate`. 
- `Purge` physical before metadata. 

## PHASE 5 — Security + API verification

**No payment/billing. No production.** 
- **Agency own `GET /api/agency/documents/storage-usage`** `requireAgency`,`requirePermission documents.view`,`agency_id` server-set by `AgencyContext`, no `agency_id` request; `AuthorizesApi`,`AgencyContext`,`EnsureMfaVerified`,`AuthenticateClerkOrSanctum`,`CorrelationId`,`SecurityHeaders`,`RateLimiter`. Agency A cannot B usage/files. `SecureFileStore`,`DocumentController`,`MediaController`,`AuthorizesApi`,`scan_status`,`hidden`,`DocumentAccessLog`,`AuditLog`, `404/403`. No private URLs. 
- **Super admin** `PUT/PATCH /api/admin/agencies/{id}/storage-quota`, `admin.manage_subscriptions` + `super_admin`, `Agency::whereKey`, `lockForUpdate`, `AuditLog`, `admin` no. `limit_bytes`,`is_unlimited`. no billing. 
- **`POST /api/agency/documents`, `POST /api/agency/documents/{id}/versions`, `POST /api/agency/media`** `documents.upload`,`documents.update`,`manage_media`,`upload_media`, `MalwareScanner`,`MALWARE_SCAN_FAIL_CLOSED`,`UploadSecurity`,`SecureFileStore`,`FileVaultCrypto`,`AuthorizesApi`,`AgencyContext`,`EnsureMfaVerified`, `Property::agency`, `Document::agency`, `MediaFile::agency`,`DocumentFolder`. 
- **`PATCH /api/admin/agencies/{id}/subscription`** preserved `limits_override`; `SubscriptionPlan`,`AgencySubscription`,`PlanLimits`. `storage_mb`,`storage_limit_bytes`. `AdminAgencyOversight`. 
- **`AgencyContext`, `AuthorizesApi`, `EnsureMfaVerified`, `RolePermissions`, `Permissions` untouched. `SecureFileStore` untouched. `MalwareScanner`,`ClamAV`,`Disabled`,`FileVaultCrypto` untouched.** `MediaController` added `use DB`; no security lowering. 
- **`HTTP 402` appropriate** `PlanLimits::deny` uses402; storage `402 plan_limit_reached` + `storage_quota_exceeded`,`storage_full`, no payment. Consistent `success=false`. 
- **Direct storage writes cannot bypass app authorization.** Private `documents`/`quarantine`; no public perm R2; `documents` `serve=false`; `Map` separate no agency quota. Low-level `SecureFileStore::putBytes`,`storeUpload`,`CloudflareR2Storage::putObject` not automatically quota; **no current unguarded HTTP route; future callers must `reserve` + preserve `scan`.** 
- `SecureFileStore::storeUpload('quarantine')` no reservation; not permanent; no malware bypass. `SecureFileStore::move`. no. 
- no `MALWARE_SCAN_FAIL_CLOSED=false`, no `FILE_VAULT_ENCRYPTION=false`, no scanner disabled. 

## PHASE 6 — Migration verification on isolated DB

`backend/database/migrations/2026_12_03_000001_create_agency_storage_quota_tables.php`. `php artisan migrate --force` on `taisartownhub_quota_test`. **not `migrate:fresh`, not `db:wipe`, not `DROP DATABASE`, no production.** 

- `agency_storage_quotas`:
  - `agency_id varchar(64) NOT NULL PRIMARY KEY`
  - `limit_bytes bigint(20) unsigned NULL` (null=default;0=no storage;not unlimited)
  - `is_unlimited tinyint(1) NOT NULL DEFAULT 0`
  - `updated_by bigint(20) unsigned NULL`, `KEY`, FK `users.id ON DELETE SET NULL`
  - `created_at`,`updated_at`
  - FK `agencies.id ON DELETE CASCADE`
  - **no `id`.** Laravel `AgencyStorageQuota::$primaryKey='agency_id'`, `incrementing=false`,`keyType=string`.
- `agency_storage_reservations`:
  - `id char(36) NOT NULL PRIMARY KEY`
  - `agency_id varchar(64) NOT NULL`, KEY, FK `agencies.id ON DELETE CASCADE`
  - `token varchar(128) NOT NULL UNIQUE`, `bytes bigint(20) unsigned NOT NULL`, `category`, `status`,`source`,`expires_at`,`released_at`,`committed_at`,`meta`,`created_at`,`updated_at`
  - `UNIQUE KEY token`, `KEY agency_id+status+expires_at`, `KEY agency_id+status`,`KEY agency_id`,`KEY expires_at`.
  - `meta longtext ... CHECK json_valid`, `CHECK TABLE OK`. no `bytes` negative `max` + unsigned.
- `agency_storage_reservations.token` **unique, tenant-scoped `agency_id . ':' . token`, `mb_substr 128`.**
- `expires_at`, `STATUS_EXPIRED`, cleanup; `released_at`,`committed_at`.
- usage queries indexes `agency_id`,`status`,`expires_at`,`token`.
- **InnoDB utf8mb4.**
- `CHECK TABLE agency_storage_quotas; CHECK TABLE agency_storage_reservations` `OK`.
- `down()` no-op no `DROP`. no numeric `CHECK` on new `limit_bytes` but `unsigned`. 
- **MariaDB `json` longtext**, production MySQL8 `json`; not verified MySQL8. `timestamp` etc. `ON DELETE`. no `CREATE` syntax issue on MariaDB. `no` MySQL8 verified. `schema` `agencies` `users` existing. 
- production `migrate:status`, backup before. 

## PHASE 7 — Regression results (executed)

Commands + actual results, no hidden failures:
- `php -l` all changed PHP: no syntax errors. (`php artisan` boot also.) 
- `php artisan test --testsuite=Unit`: **23 passed / 323 assertions.** 
- `composer validate --no-check-publish`: **valid.** 
- `npm --prefix frontend run lint`: **passed.** 
- `npm --prefix frontend run test`: **183 passed / 10 suites / 0 failed.** 
- `git diff --check`: **clean.** 
- `php artisan route:list...`. no. 
- `CHECK TABLE`. 
- Feature on isolated MariaDB above. 
- **Not run on production. No production `.env`. No production `migrate`. No `migrate:fresh`,`db:wipe`,`DROP`. no `APP_KEY`. no secrets. no `MALWARE...`/`FILE...`.** 

`The system cannot find the path specified.` emitted by Laravel `Storage::fake` cleanup on this Windows test environment; tests still passed. **Not hidden; no effect on results.** `original no-DB` `SQLSTATE` blockers. `FileVault...` relevant not full `MALWARE_SCAN_FAIL_CLOSED=false`. 

## Unresolved issues + limitations

1. **MariaDB 10.4.32 not MySQL 8; no production MySQL.** `lockForUpdate` InnoDB verified local. Production MySQL8 `GET_LOCK`, timestamp, JSON, `unsignedBigInteger`, `ON DELETE`, `CHECK` need verify. 
2. **No production verification; no production migration; no production API; no production scheduler; no production R2.** 
3. **Full duplicate API idempotency incomplete.** `Idempotency-Key` + unique reservation token prevents double reservation; same `Document`/`Media` response not guaranteed. 
4. **No `storage:recalc-agency-storage` CLI; `reconcile()` + admin.** Physical encrypted/R2 actual byte reconciliation not automatic. `size_bytes` source. `orphan` `Purge`. 
5. **`Document::status=quarantined` + `scan_status=skipped` counts physical until permanent; `DocumentQuarantine` no permanent; production `MALWARE_SCAN_FAIL_CLOSED=true`.** no scanner bypass. `vault:purge-quarantine`. 
6. **`SecureFileStore::putBytes`,`storeUpload`,`CloudflareR2Storage::putObject` low-level require caller quota; no current unguarded HTTP; no R2 production.** `Map` platform no agency; no-byte routes no. 
7. **no `agency_storage_*` `used_bytes`; no automatic DB trigger recalculation; no used counter to reset.** no negative. 
8. **Frontend doesn't render quota; API added; no production UI check.** no frontend change. 
9. **`PurgeQuarantine` `vault:purge-quarantine` scheduling production not verified; no production scheduler.** `Purge`. no. 
10. **`Media::destroy` permanent semantic change**; preserves referenced active listing + physical safety; frontend tests passed. `Document` soft trash unchanged. 
11. **no `Payment`/`billing`.** `PlanLimits` payment commerce preserved. `admin` no billing. 
12. **R2 not production.** 
13. **original `phpunit.xml` `MALWARE_SCAN_FAIL_CLOSED=false`,`MALWARE_SCAN_ENABLED=false`,`DB...`; isolated `phpunit.quota.xml` stricter `MALWARE...true`; not modified.** 

## Production deployment requirements

No production deployment authorized. Before production:
1. backup DB + `storage/app/private/documents`,`quarantine`,`app/public`,`.env`; preserve `APP_KEY`,`MALWARE_*`,`FILE_VAULT_ENCRYPTION`,`DB_*`,`QUEUE_*`,`CACHE_*`,`MAIL_*`,`R2_*`,`JWT`, etc. no secrets print. no production `.env` edit here. `chmod 600`. 
2. production-like **MySQL 8** isolated copy/test DB, not production; verified backup; no `migrate:fresh`,`db:wipe`,`DROP`. 
3. `composer install --no-dev --optimize-autoloader`; no `composer require` prod; `php artisan migrate --status`, then `php artisan migrate --force`; `config:clear`,`cache:clear`,`config:cache`,`optimize`,`route:cache`,`view:cache`,`queue:restart`. no `APP_KEY`. 
4. run full `php artisan test` + `MysqlConcurrencyTest` + `AgencyStorageQuotaEnforcementTest` + `AgencyStorageQuotaConcurrencyTest` + `PlanLimitEnforcementTest`,`FileVaultSecurityTest`,`MalwareScanningTest`,`MalwareUploadEnforcementTest`,`CrossTenantDocumentAccessTest`,`AgencyDataSeparationTest`,`AgencyContextTest`,`EncryptionAtRestTest`,`DocumentSharesTest`,`MysqlConcurrencyTest`, frontend `lint`,`test`,`composer validate`,`php-l`,`git diff --check`. 
5. verify `migration` tables + `CHECK TABLE`, FKs, unique, indexes; `AgencyStorageQuotaService::reconcile`,`PlanLimits::usage`. no production test users. 
6. `MALWARE_SCAN_FAIL_CLOSED=true`,`MALWARE_SCAN_ENABLED=true`,`FILE_VAULT_ENCRYPTION=true`, real scanner, no public; `MALWARE...` no. 
7. `GET /api/agency/documents/storage-usage`, `PUT/PATCH /api/admin/agencies/{id}/storage-quota`, `/api/health`,`app:production-check`,`MFA`,`tenant`,`Audit`. 
8. `vault:purge-quarantine` + `queue` + `schedule` + backups. 
9. R2 separate private + scoped + connectivity + quota. no production. 
10. `402`. no payment. 

## Exact final verification status

- **2GB enforced across every agency stored-byte upload entry point in code**, not just frontend: `POST /api/agency/documents`, `POST /api/agency/documents/{id}/versions`, `POST /api/agency/media` multipart; shared across `documents`,`document_versions`,`media`,`properties`,`images`,`videos`,`banners`, trashed retained; `Document::withTrashed`,`MediaFile::withTrashed`,`DocumentVersion`,`Scan`,`Secure`,`vault`; `used+reserved+requested<=limit`. 
- **No-byte/platform routes not quota because no agency stored bytes** (`AgencyVideo`,`Property`,`DealerFile`,`Map`,`Support`). External URLs no. Low-level not self-enforcing. R2 not prod. 
- **Default `2147483648`; admin `0`,`null`,`is_unlimited`,`storage_*`; `PlanLimits`.** 
- **Verified locally on isolated MariaDB + actual two-process; not production MySQL8.** 
- **Not claiming production completion.**

**No secrets. No production changes. No destructive commands. `MALWARE_SCAN_FAIL_CLOSED=true`. Vault preserved. No payment.**

