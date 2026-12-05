# DATA_PERSISTENCE_SOURCE_OF_TRUTH

## Verdict summary

| Area | Canonical store | Writer | Legacy mirror / reconciliation | Status |
|---|---|---|---|---|
| **Property / listings** | MariaDB `properties` (Laravel `App\Models\Property`, soft-deleted) | `PropertyController` (`POST /properties`, `PATCH /properties/{id}`, `DELETE /properties/{id}`, `POST /properties/{id}/restore`, moderation/visibility routes). Frontend `AppContext` property actions call these endpoints. The legacy workspace no longer receives `properties` for write. | `business_records.collection='properties'` is a **mirror**, not the source. `PropertyController::mirrorToLegacyStore()` uses `BusinessRecord::put(...)` (`updateOrCreate`) and soft-deletes/restores the mirror; it never deletes payload data. | `FIXED` for new writes; legacy-only rows **not** auto-promoted; reconciliation command **PENDING** |
| **Finance deal core** | **CONFLICT / PENDING.** Schema + `FinanceController` + `TransactionController` use `transactions` (+ `transaction_payments`, `commissions`). Current `AdminTransactions` uses `AppContext` which writes `business_records.collection='transactions'` via `/api/workspace`. | Two structural writers exist. Current UI uses workspace; `/api/agency/transactions` + `/api/transactions` relational APIs exist. | `business_records.collection='transactions'` retained; `Transaction::businessRecord()` reads a mirror if present. No idempotent two-way reconciliation implemented. | **PENDING OWNER DECISION**; see gap report |
| **Finance payments** | **CONFLICT / PENDING.** Relational `transaction_payments` vs `business_records.collection='payments'`. | `FinanceController::storePayment/destroyPayment` vs workspace sync. | Preserved; no deletion. | **PENDING OWNER DECISION** |
| **Finance commissions** | **CONFLICT / PENDING.** Relational `commissions` vs `business_records.collection='commissions'`. | `FinanceController::storeCommission/updateCommission` vs workspace sync. | Preserved; no deletion. | **PENDING OWNER DECISION** |
| **Dealers / sellers / buyers** | MariaDB `dealers` for dealer/agency; seller/buyer registries currently `business_records.collection='sellers'/'buyers'` via workspace. Seller/buyer references in transactions are names + ids, not a normalized FK. | `DealerController` for dealers; `AppContext` + `WorkspaceController` for seller/buyer. | Not merged; no harm done. | `REVIEWED`; no change made |
| **CMS / projects / media / files** | MariaDB appropriate relational or `business_records` as existing code uses. | Existing controllers + workspace. | Preserved. | `REVIEWED` partial; no change |
| **MariaDB vs D1 / second DB** | **Hostinger Laravel + MariaDB only.** No D1, no second app DB. | — | — | `REVIEWED` |
| **File bytes** | **Private Cloudflare R2** is target; `SecureFileStore` controls. `AGENCY_DOCUMENTS_DISK=documents` kept. `documents` disk is currently **local private**; `r2` disk optional. | `SecureFileStore`, `AgencyDocumentController`. | No `.env` change made; R2 not switched on. | **BLOCKED**: no R2 credentials/authorized session; `r2:smoke` not run |
| **Malware** | Separate private ClamAV only (`MALWARE_SCANNER=clamav`, `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`). | `Scanner`, `SecureFileStore`. | No fake clean; unscanned not marked clean. | **BLOCKED** in production: no scanner host/secrets; tests use fake scanner in isolation |

## Property canonical write path (FIXED)

1. UI calls `AppContext.addProperty/updateProperty/deleteProperty/restoreProperty` or `AdminProperties` which calls `addProperty/deleteProperty`.
2. `AppContext` uses `api.createProperty` → `POST /api/properties`, `api.updateProperty` → `PATCH /api/properties/{id}`, `api.deleteProperty` → `DELETE`, `api.restoreProperty` → `POST .../restore`.
3. `PropertyController` authorizes (`create_properties`/`properties.create`, `edit_properties`/`properties.update`, `delete_properties`/`properties.delete`, `properties.approve` for moderation), tenant-checks (`assertCanManage` + `agency_id`), validates (title/price/phase/sector/size, phase/sector canonicalization, sensitive finance fields gated, dealer-in-agency), generates `prop_*` id, computes slug, applies approval/visibility rules, records `property_status_history`, notifies, audits `property.*`.
4. `properties` row is saved in a DB transaction with `lockForUpdate` agency quota check. `approval_status='draft'`, `visibility='private'` on create. `submit=true` → `pending` (separate from UI which uses draft).
5. `mirrorToLegacyStore` writes a `business_records` `properties` mirror via `BusinessRecord::put` (`updateOrCreate`, not delete) + `agency_id`. Delete soft-deletes both; restore is **atomic DB transaction**; lockForUpdate; recheck `assertCanManage`; clear `deleted_at` + `deletedBy`; `draft`+`private`; `PropertyStatusHistory` rethrown; `mirrorToLegacyStore` rethrown after `Log::error`; rollback on any failure.
6. AppContext re-reads `GET /properties?scope=...` and maps with `mapApiProperty`. **No frontend `localStorage` write for production business records** (`readStored` returns fallback unless `IS_DEMO`; localStorage keys scrubbed). Workspace autosave no longer includes `properties`.
7. Public scope only returns `publiclyVisible` + `listing_purpose='sale'` agency-owned + approved + unexpired; `publicPropertyPayload` allowlist; sensitive `purchasePricePKR`/`sellingPricePKR`/`internalNotes` hidden unless finance/sensitive grant.
8. **Public listings are agency-first**: nav repurposed to Agencies + Listings; `/properties` retained; `/projects`/`/project-detail` redirect `/properties?purpose=sale`; internal `/admin/properties` ERP retained.

### Legacy `BusinessRecord` preservation + idempotent reconciliation
- `BusinessRecord::put` uses `updateOrCreate(['collection','record_id'], ...)`; mirroring is idempotent. Existing payload is not destroyed. `deleted_at` soft-deletes, restorable.
- `Property::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail()` + `deleted_at=null` + `deletedBy=null` + `draft`/`private` + mirror `deleted_at=null`. No `forceDelete`, no `deleted` removal, no destructive SQL.
- **Legacy-only `business_records.collection='properties'` rows are not deleted.** A safe one-way promotion from legacy-only rows to `properties` is **not implemented** in this session. `platform:legacy-backfill` can dry-run **agency ownership** reconciliation (`--apply` requires verified backup + `--backup`, rollback journal) but does not create missing `properties` rows. Status **PENDING**.
- `platform:legacy-ownership` is read-only. No production reconciliation was run; no customer data deleted.

## Finance (PENDING OWNER DECISION / not safely fixed)

There is no single canonical source today. This is honest risk, not a claim.

- `Transaction` model + `transaction_payments` + `commissions` + `payment_schedules` exist with tenant-safe relations, soft deletes on payments, voiding, approval, locking, concurrency-safe deal numbering. `FinanceController` implements deal/payment/commission state machine + audit.
- `WorkspaceController` also persists `transactions`/`payments`/`commissions` as `business_records` with MERGE default, `mode=replace` guard, RESERVED_KEYS stripping, money-key validation, `auditFinancialSync`, agency scoping. **Current `AdminTransactions`** writes via `/api/workspace`.
- Current UI `Transaction` uses `status`, `dealAmountPKR`, `balancePKR`, `advancePKR`, `commissionPKR`, `notes`, `voided`; relational schema uses `dealStatus`, `agreementAmountPKR`, `remainingBalancePKR`, `commissionAmountPKR`, `dealStatus` + `voided_at`. These shapes differ. `Transaction::recalculateStatus()` derives payment totals on the relational side; the UI derives ledger totals on the workspace side.
- `commissionEntries` uses `amountPKR`, `paidPKR`, `status`; relational `commissions` uses different columns. `payDealerCommission` currently mutates local state + workspace ledger; `FinanceController::updateCommission` is a separate API.
- No dual-write, no idempotent two-way mirror, no backfill between `business_records` finance and relational finance was added. Adding one would require field mapping + idempotent keys + tests and is **not a safe silent change**.
- **Data is preserved in both stores; neither is deleted.** But the read model can diverge between current ERP UI and `FinanceController`. A safe source-of-truth decision + migration is required before claiming canonical finance.

### Required next step (not done)
Choose one: (a) make relational finance canonical, migrate `AppContext` finance actions to `/api/agency/transactions` + payments/commissions, block workspace finance writes, add idempotent backfill + consistency tests; or (b) declare `business_records` canonical for current ERP UI, make relational `FinanceController` read/mirror only, add explicit anti-parallel-write tests. **Owner decision + tests required.**
