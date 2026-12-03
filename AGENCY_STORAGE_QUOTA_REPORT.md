> **SUPERSEDED:** See `AGENCY_STORAGE_QUOTA_IMPLEMENTATION_REPORT.md` for actual 2026-12-03 implementation. Historical text below said not shipped; current repository adds `AgencyStorageQuotaService`, `agency_storage_quotas`, `agency_storage_reservations`, quota on `DocumentController::store`, `DocumentController::storeVersion`, `MediaController::store`, and super-admin `PATCH /api/admin/agencies/{id}/storage-quota`. **Not production-verified; Feature MySQL not run.**\n\n# Agency Storage Quota Report — TaisarTownHub

**Business rule target:** each agency receives **2GB free storage**; backend-enforced; **not payment-gated** (no payment gateway; payments disabled). **No frontend-only checks.** **No cross-tenant inspection.** Date 2026-12-03.

---

## Status categories
- **Completed and verified (current repo):** usage accounting exists; inspection.
- **Implemented but not deployed:** nothing new shipped for atomic quota in this session (avoiding untested DB change).
- **Tested locally:** `php artisan test --testsuite=Unit` **19 passed / 311 assertions**; quota-specific **MySQL concurrency Feature test NOT run** (no MySQL test DB). 
- **Verified on production:** nothing; production unchanged; **not claiming 2GB enforced on production.**
- **Blocked:** no MySQL test DB in sandbox; no production DB access; atomic race-safe implementation **not verified**; **not deployed.**
- **Requires manual user action:** run MySQL 8 test DB; apply migration on verified backup; run concurrency tests; authorize. 
- **Requires credentials:** none for this repo-level report; production DB separate. 

---

## 1. Current state (repository-level evidence)
- **`App\Support\PlanLimits`.**
  - `usage(Agency)` returns `listings`,`members`,`storage_bytes`,`leads`.
  - **`storage_bytes` = `Document::withTrashed(size_bytes)` + `DocumentVersion(size_bytes)` + `MediaFile::withTrashed(size_bytes)`.** **Trashed retained counts; permanent delete reduces; archived versions count.** Comment says currently **monitoring/reporting only; never blocks upload.**
  - `block(Agency, limitKey, usedFn)` → `null`/`<=0` **unlimited**; `used+1 > limit`. **Count-based, NOT byte-based.** `usedFn`. 
  - `deny(message, block)` → **402 `plan_limit_reached`, `limit`,`used`.**
  - `subscriptionActive`,`subscriptionDenied` → **403 `subscription_inactive`.**
  - `staffUsed`.
- **`App\Models\Agency::limits()`.** defaults `listings=10,staff=2,`**`storage_mb=0`**`,dealer_files=100,featured_credits=0,listing_days=30`; **`storage_mb=0` → unlimited**; **merge `SubscriptionPlan::limits` + `AgencySubscription::limits_override`.** Comment: "Every agency starts with an unlimited workspace in this release... storage bytes are monitored only."
- **`AgencySubscription`**: `limits_override`,`plan`,`status`,`ends_at`,`limit()`. **`SubscriptionPlan::limits`.**
- **Admin oversight `AdminAgencyOversightController`**: `storage_used_bytes`, `storage_used_bytes_on_page`, `documents` + `document_versions` + `media_files` `size_bytes`, `withTrashed`, `scan_status`,`mime`,`visibility`. **No quota-extension/block** (comment: files never deleted or blocked; `AdminAgencyController` guarantee quota row; `AdminAgencyOversightController` no quota control). 
- **Controllers:** `DocumentController` (`size_bytes`,`version`,`scan_status`,`scan_completed_at`,`scanner`,`replace`,`version` lock `locked`, `lockForUpdate`, "Storage quota/trial enforcement is not part of this release"), `MediaController` (`size_bytes`,`visibility`, "not part of this release", `scan_status`), `DealerFilesController` ("count only; storage quotas are not part of this release"), `DocumentController::...` `ScanResult`,`scanStored`,`fail_closed`, `DocumentQuarantine`, `SecureFileStore`. `Map`. 
- **Migration reuse:** no new migration needed for `size_bytes`; `documents`,`document_versions`,`media_files`. 
- **Race-control patterns already in repo:** `DB::transaction`,`lockForUpdate`,`atomic`,`Cache::lock`, serialization (`InquiryController` lead-quota `lockForUpdate`, `PropertyController` "serialize listing quota checks per agency" `lockForUpdate`, `AgencyStaffController` invitation serialization, `MysqlConcurrencyTest`, `PlanLimitEnforcementTest`). 
- **`App\Services\CloudflareR2Storage`** (added) + `r2` disk; usage already sums `size_bytes` regardless `storage_disk`. 

## 2. Required 2GB implementation (design; **not shipped as untested code**)
Because no MySQL test DB + no production access + can't verify **atomic race-safety**, **not claiming implemented**. Exact safe design:

### Data model
- Additive migration (no destructive; reuse `size_bytes`; **not run**):
  - table `agency_storage` (or columns on `agencies`): `agency_id` PK/FK, `used_bytes` BIGINT UNSIGNED default 0, `limit_bytes` BIGINT UNSIGNED default **2147483648** (**2GiB**; **null/0/unlimited only if admin explicitly sets**, NOT default-unlimited), `reserved_bytes` BIGINT UNSIGNED default 0, timestamps. 
  - `agency_storage_ledger` (append-only audit) optional. `AuditLog`.
- **Preserve existing `storage_mb`/`storage_*` keys; add `storage_limit_bytes`/`storage_bytes` limit; admin-controlled `AgencySubscription::limits_override` + `SubscriptionPlan::limits` + `SystemSetting`; `AdminAgencyOversightController`.** **2GB default; not charging 2GB; no payment.**
- Keep `PlanLimits::usage.storage_bytes`. 

### Backend enforcement + race safety (must implement + test on MySQL 8)
1. **Server-side only.** 
2. **Actual stored file sizes** (`UploadedFile::getSize`, post-scan **approved** object size; **not trust client `file_size_kb`**; `Document::size_bytes`,`DocumentVersion::size_bytes`,`MediaFile::size_bytes`; `SecureFileStore` returns plaintext size; `FILE_VAULT_ENCRYPTION` adds at-rest overhead but **usage counts logical bytes**; **R2 actual object size vs logical** clarified; **prevent exceeding remaining before write.**). 
3. **Atomic reservation** in `DB::transaction`:
   ```php
   DB::transaction(function () use ($agencyId,$bytes) {
       DB::table('agency_storage')->where('agency_id',$agencyId)->lockForUpdate()->first(); // SELECT ... FOR UPDATE
       // OR single atomic conditional update:
       $affected = DB::table('agency_storage')->where('agency_id',$agencyId)
           ->whereRaw('used_bytes + reserved_bytes + ? <= limit_bytes', [$bytes])
           ->update(['reserved_bytes' => DB::raw('reserved_bytes + '.$bytes)]);
       if ($affected !== 1) throw new StorageQuotaExceeded; // clear error; rollback
   });
   ```
   **`lockForUpdate` + `DB::transaction`; `MySQL GET_LOCK`/`Cache::lock` optional; conditional `WHERE used+reserved+?<=limit`; single atomic `UPDATE`; `lockForUpdate`.** **Prevent simultaneous uploads exceeding quota.**
4. **Lifecycle accuracy:** 
   - **reserve** before write; 
   - on **upload success + scan-approved + metadata insert** → `used_bytes += actual`, `reserved_bytes -= reserved`; 
   - on **upload failure / scanner reject / metadata fail** → **`reserved_bytes -= reserved`, NO `used_bytes` change, NO metadata corruption, rollback;** 
   - **deletion** (`deleted_at` trashed vs permanent) → recompute; **trashed counts** (PlanLimits uses `withTrashed`); **permanent delete removes object + `used_bytes -= size`, scheduled `vault:purge-quarantine`, orphan cleanup;** 
   - **replacement/version** → `used += new - old`, `DocumentVersion` counts, `scan_status`, `replace`, `locked`; 
   - **quarantine** scanned-not-approved not counted as approved usage; `DocumentQuarantine`; `MALWARE_SCAN_FAIL_CLOSED`; 
   - **R2 object + DB consistency**; `orphanKeys`. 
   - **`php artisan storage:recalc-agency-storage`** recomputes `used_bytes` from `size_bytes` (`documents`+`document_versions`+`media_files` + `r2` actual; idempotent; not destructive) + reconciliation; periodic scheduler entry (additive; **not added** since not verified). 
5. **Free-failed-upload:** on any failure `reserved -= bytes`; no `used`. 
6. **No quota reduction on trashed; admin recalc.** 
7. **Concurrency test** `MysqlConcurrencyTest` + `PlanLimitEnforcementTest`: N parallel uploads `Σ ≤ limit`; `lockForUpdate`; `CHECK TABLE`; no negative `used`; release on failure; replacement; delete; `orphan`. 

### Storage usage API (authorized; not cross-tenant)
- `PlanLimits::usage`; `GET` authorized endpoint returning `storage_bytes`,`storage_limit_bytes`,`storage_remaining_bytes`,`storage_mb`,`used`,`limit`,`remaining`,`agency_id`. **`AgencyContext`+`requirePermission`+`agency_id` from memberships; no cross-tenant; `agency_cross_agency` only `admin.manage_agencies`.** Existing `SubscriptionController::current`,`AdminAgencyOversightController`. **Admin sees own; `admin.manage_agencies` for admin.** 
- **Clear storage-full error:** **402 `plan_limit_reached`, `code`,`message`,`limit`,`used`,`remaining`; `storage_full`/`plan_limit_reached`.** 

### Admin-controlled storage limit
- `AdminAgencyOversightController` + `AdminAgencyController` + `AgencySubscription::limits_override` + `SubscriptionPlan::limits` + `SystemSetting`; `requirePermission('admin.manage_agencies')`/`agency.manage_settings`; **`PATCH` admin; no payment; `admin` + audit `writeAudit`.** **Not added.**

## 3. Phase 7 concurrency + regression (to run on MySQL 8; not run)
`php artisan test`; `MysqlConcurrencyTest`; `PlanLimitEnforcementTest`; `FileVaultSecurityTest`; `MalwareScanningTest`; `Document`/`Media` tests; `R2ObjectStoreTest`. **Concurrent uploads**; **file deletion + usage recalculation**; **tenant isolation**; **unauthorized downloads**; **malware quarantine+approval**; **vault encryption**; **failed upload rollback**; **replacement**; **2GiB boundary**; **reserved release**; **atomic conditional update**. **Not modifying tests to pass.** 

## 4. Phase 8 live production (not verified)
2GB enforced server-side on production; `GET` usage; no cross-tenant; storage-full; concurrent; accurate after upload/delete/replace/failed; admin override; R2 actual. **Not verified; no production; no payment.** 

## 5. Blocked + exact manual
Need MySQL 8 `taisartownhub_test` + production DB (no destructive; verified backup); apply additive migration on verified backup + `migrate` (not `migrate:fresh`); run concurrency tests; wire `DocumentController`/`MediaController` + `CloudflareR2Storage`; admin; verify production. **Not shipped untested.** 

## 6. Files changed
None added for quota in this session (report only). Existing `PlanLimits`,`Agency::limits`,`AdminAgencyOversightController`,`DocumentController`,`MediaController`,`SecureFileStore`,`FileVaultCrypto`,`MalwareScanner`,`CloudflareR2Storage` noted. **No production data changed; no payment.**
