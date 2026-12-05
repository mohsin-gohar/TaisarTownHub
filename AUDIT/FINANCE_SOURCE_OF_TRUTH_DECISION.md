# FINANCE_SOURCE_OF_TRUTH_DECISION

**Status: `PENDING OWNER DECISION`.** No canonical cutover performed. No financial records deleted, overwritten, migrated, or silently merged. No production `.env`, DB, `APP_KEY`, secret. No payment enabled. `PAYMENTS_ENABLED=false`. Honest evidence. Source paths/routes/tests cited. `PARTIAL`/`NOT TESTED`, not `PASS` production.

## 1. Current data stores (actual)

### A. Legacy workspace: `business_records`
`App\Models\BusinessRecord`, `business_records`. Generic JSON `payload`, `collection`, `record_id`, `agency_id`, `deleted_at`. `BusinessRecord::put` = `updateOrCreate(['collection','record_id'],...)` idempotent, no delete. **Current `AdminTransactions`** calls `AppContext` add/update/payment/commission actions; `AppContext` `saveWorkspace` PUT `/api/workspace` sends `transactions`, `payments`, `commissions`. `WorkspaceController::COLLECTIONS` + `FINANCIAL`, `MONEY_KEYS`, `RESERVED_KEYS`, agency scoping, `mode=replace` guard, `auditFinancialSync`, `MAX_ROW_BYTES`. **Canonical today for current ERP UI.** But no DB-level finance constraints, no overpayment recalculation on `payments`, no FK, field names differ. 
- `business_records.collection='transactions'`: frontend `Transaction`.
- `business_records.collection='payments'`: `PaymentEntry`.
- `business_records.collection='commissions'`: `CommissionEntry`.
**Reads:** `WorkspaceController::show/catalog`, `applyServerData`, `AppContext`. `Transaction::businessRecord` reads matching `business_records.collection='transactions'`. 
**Writes:** `WorkspaceController::save/syncList`. `PropertyController` separate property mirror not finance. No UI uses `api.getAgencyTransactions` for current `AdminTransactions`. **No parallel current-UI writer to relational finance.** But relational APIs still independently writable. **`api.getAgencyTransactions`, `getAgencyCommissions`, `getFinanceSummary` unused by AdminTransactions**; `getAgencyLeads` CRM. 

### B. Relational finance: `transactions`, `transaction_payments`, `commissions`, `payment_schedules`
- `transactions`: `App\Models\Transaction` `SoftDeletes`, `keyType=string`, `agency_id`, `created_by`, `propertyId`, `dealNumber`, `agreementAmountPKR`, `advancePaymentPKR`, `remainingBalancePKR`, `commissionAmountPKR`, `commissionStatus`, `dealStatus`, `paymentStatus`, `voided_at`, `approved_at`. No `sellerId`/`buyerId` relational FK; `sellerName`/`buyerName`, `propertyTitle` snapshot. `dealerId`. `transactionType`.
- `transaction_payments`: `TransactionPayment` `SoftDeletes`, `agency_id`, `transaction_id`, `amount` decimal, `type token/advance/installment/refund`, `method cash/bank_transfer/cheque/online/other`, `reference`, `receipt_no` unique incl soft, `received_at`, `recorded_by`, `notes`. Correlated `whereHas transaction agency` on `Transaction::payments`. `recalculateStatus`. `totalPaid`, `outstandingBalance`.
- `commissions`: `Commission` no SoftDeletes model, `agency_id`, `transaction_id`, `dealer_id`, `user_id`, `beneficiary_type`, `amount`, `rate`, `status`, `accrued_at`, `paid_at`, `paid_by`, `notes`. **No `paid_amount` partial ledger** in schema; partial status maybe. `Transaction::commissions` correlated. No explicit commission payout table separate from `paid_at`.
- `payment_schedules`: `agency_id`, `transaction_id`, `installment_no`, `due_date`, `amount`, `status`, `paid_at`, `notes`. Not same as `payments`. 
**Reads/writes:** `FinanceController`, `TransactionController`, routes `/api/agency/transactions`, `/api/agency/transactions/{id}/payments`, `/api/agency/transactions/{id}/schedules`, `/api/agency/transactions/{id}/commissions`, `/api/agency/commissions`, `/api/agency/reports`, `/api/transactions`, `/api/transactions/{id}` legacy `TransactionController`. `FinanceController` returns `businessRecord`. **`TransactionController`** separate legacy `store`; no mirror to `business_records`, no `FinanceController` field mapping. **`FinanceController::store`** not alias `TransactionController::store`. 
**No `FinanceController` → `business_records` mirror.** `businessRecord` only if exists. **No `business_records` → relational backfill.**

### C. Not financial source
`Expense`, `SubscriptionInvoice`, `AgencySubscription`, `PaymentSchedule`, `Dealer` commission fields are separate. `Dealer.totalEarnedPKR`, `totalCommissionPaidPKR`, `pendingCommissionPKR` in workspace are derived aggregates (AppContext effect) not canonical ledger. `FinanceController::commissions` separate. `Payment` online Stripe/Flutterwave separate `PAYMENTS_ENABLED=false`, no silent settlement. `payments` `business_records` vs `transaction_payments` distinct. **Cash-only ledger not disabled.**

## 2. Every reader/writer summary
**Legacy writes:** `WorkspaceController::save` `merge`/`replace`, `BusinessRecord::put`, `AppContext`. **Legacy reads:** `WorkspaceController`, `AppContext`, `Transaction::businessRecord`, `FinanceController` eager `businessRecord`, `WorkspaceController::FINANCIAL` audit. **Relational writes:** `FinanceController::store/update/void/approve/storePayment/destroyPayment/storeSchedules/storeCommission/updateCommission`, `TransactionController::store`, `Transaction::recalculateStatus`, `Clerk` not. `FinanceController::destroy` soft-delete only if voided + no route `DELETE /agency/transactions/{id}`; `destroyPayment` soft-delete `transaction_payments`. **Relational reads:** `FinanceController`, `TransactionController`, `Transaction::totalPaid/outstandingBalance`, `reports`. **`PaymentController`** online payments does not read/write legacy `business_records.payments`. **No frontend calls relational finance for AdminTransactions.** `Api` has `getAgencyTransactions` etc unused.

## 3. Schema comparison + field mapping
Current UI `frontend/src/types/index.ts`, backend schema, FinanceController. Not all fields map. 

### Transaction mapping
| Frontend `Transaction` / `PaymentEntry` / `CommissionEntry` | Legacy `business_records` | Relational `transactions` | Mapping status |
|---|---|---|---|
| `id` | `record_id`, payload `id` | `id` | compatible; prefixes differ (`tx`, `txn-`, `TXN`) |
| `dealNumber` | payload `dealNumber` | `dealNumber` | `TXN-YYYY-NNNN` relational generated; UI `TXN-...`; conflicts must not auto renumber |
| `propertyId` | `propertyId` | `propertyId` nullable relational; `Rule::exists` + agency; UI requires | property canonical `properties.id`; `Rule::exists` + agency |
| `propertyTitle`, `plotNumber`, `fileNumber`, `sector` | payload | `propertyTitle`, `plotNumber`, `sector`; **no `fileNumber`** relational | snapshot; `fileNumber` legacy-only |
| `sellerId`, `sellerName`, `buyerId`, `buyerName` | payload | `sellerName`, `buyerName`; **no `sellerId`/`buyerId`** relational | name snapshot; legacy IDs not mapped; no FK |
| `dealerId`, `dealerName` | payload | `dealerId`, `dealerName`; `dealerId` no FK DB but agency check | mostly map; `dealerName` snapshot |
| `transactionType` `Sale/Purchase` | payload | `Sale/Rent/Lease/Transfer` Finance; `Sale/Purchase/Lease/Transfer` legacy `TransactionController`; **differing `Rent`** | cannot blindly map; `Purchase` vs `Transfer`; `Rent` policy `listing_purpose=sale` public; finance semantics owner |
| `agreementAmountPKR` | `agreementAmountPKR`, also UI `dealAmountPKR`, `finalSellingAmountPKR`, `purchaseAmountPKR` | `agreementAmountPKR` integer PKR | canonical `agreementAmountPKR`; extra UI aliases not canonical; `dealAmountPKR` not saved relational |
| `advancePaymentPKR` + `advancePKR` | payload aliases | `advancePaymentPKR` | prefer `advancePaymentPKR`; `advancePKR` legacy alias; `remainingBalancePKR` vs `balancePKR` |
| `remainingBalancePKR`, `balancePKR` | payload aliases | `remainingBalancePKR` derived `max(0, agreement - totalPaid)` | **derived, not trust UI**; relational `recalculateStatus` uses `payments`, `advance`? `advancePaymentPKR` + payment? `totalPaid` only `transaction_payments`; `remainingBalance` = agreement-totalPaid. `FinanceController::store` initially `agreement - advance`, creates `advance` payment, then recalculate. `balancePKR` no separate relational. |
| `commissionAmountPKR`, `commissionPKR`, `commissionPaidPKR`, `commissionStatus` | payload aliases | `commissionAmountPKR`, `commissionStatus`; paid in `commissions` | `commissionPKR` alias not canonical; `commissionPaidPKR` derived from `commissions`, not separate column; statuses differ |
| `status` `TransactionStatus` | `status` | `dealStatus`; FinanceController also accepts `status` but writes `dealStatus`; `dealStatus` values differ | **critical mapping**. `Cancelled` etc; `Completed` only `Under Transfer`; `Agreement Signed` vs `Agreed` relational. No blind map. |
| `paymentStatus`, `paymentMethod`, `paymentMode`, `transactionDate`, `expectedPossessionDate`, `internalRemarks`, `notes`, `documents` | payload | `paymentStatus`, `paymentMethod`, `transactionDate`, `internalRemarks`; **not all relational** | `notes` legacy; `expectedPossessionDate`, `documents`, `paymentMode`, `fileNumber` no relational. `internalRemarks` vs `notes`. |
| `voided`, `voidReason`, `voidedBy`, `voidedAt`, `deletedAt`, `deletedBy` | `voided`, `voidReason`, `voidedBy`, `voidedAt`, `deletedAt`, `deletedBy` payload + `deleted_at` `business_records` | `voided_at`, `void_reason`, `voided_by`, `deleted_at`, `deletedBy`? `Transaction` `$fillable deletedBy`? model has `deleted_by`, `deletedAt`? **relational `deleted_by`, `deleted_at`; no `deletedBy`** | `voided` derive `voided_at`; no hard delete. `deletedBy` name vs `deleted_by`. |
| `approved`, `approved_at`, `approved_by` | `approved_at` etc if payload | `approved_at`, `approved_by` | retain; not current UI. |
### `payments`
| `PaymentEntry` | `business_records.payments` | `transaction_payments` |
| `id`, `transactionId`, `amountPKR`, `method`, `paidAt`, `recordedBy`, `note` | same payload | `id`, `transaction_id`, `amount`, `type`, `method`, `reference`, `receipt_no`, `received_at`, `recorded_by`, `notes`, `agency_id` | amount rename; method map `'Bank Transfer'`→`bank_transfer`, `'Cash / Cheque'`→`cash/cheque`, `'Online Transfer'`→`online`, `'Pay Order'`→? no `pay_order`, would map `other`; `paidAt`→`received_at`; `note`→`notes`; `recordedBy` user id/name; type missing legacy. |
### `commissions`
| `CommissionEntry` | `business_records.commissions` | `commissions` |
| `id`, `transactionId`, `dealerId`, `dealerName`, `amountPKR`, `paidPKR`, `payouts`, `status`, `accruedOn`, `note` | payload incl payouts | `id`, `transaction_id`, `dealer_id`, `user_id`, `beneficiary_type`, `amount`, `rate`, `status`, `accrued_at`, `paid_at`, `paid_by`, `notes`, `agency_id` | `amountPKR`→`amount`; `paidPKR` + `payouts` legacy **not** full relational partial-payout ledger; `dealerName` snapshot legacy; status `Pending Accrual/Accrued/Partially Paid/Paid/Cancelled` vs relational; no `accruedOn` mapping exact; `paidAt` vs `accruedOn`. |

## 4. Status mapping
**Transaction `status` vs `dealStatus`.** UI `Draft,Negotiation,Agreement Signed,Token Paid,Advance Received,Payment Pending,Partially Paid,Fully Paid,Under Transfer,Completed,Cancelled`. Relational `FinanceController` `Draft,Negotiation,Agreed,Completed,Cancelled` creation + forward `Agreement Signed`, `Token Paid`, etc; `TransactionController` `Draft,Negotiation,Agreement Signed,Token Paid,Advance Received,Payment Pending,Partially Paid,Fully Paid,Under Transfer,Completed,Cancelled`. **Two relational APIs differ**; current UI legacy. `FinanceController::store` forbids terminal create; `TransactionController` `dealStatus` set. 
**Payment status.** UI `paymentStatus` `Pending/Partially Paid/Fully Paid`, `impliedStatusByPayment`, `dealMoney`. Relational `Transaction::recalculateStatus` `Pending/Partially Paid/Fully Paid`. But legacy doesn't enforce; `commissionStatus` separate. 
**Commission.** UI `Pending Accrual/Accrued/Partially Paid/Paid/Cancelled`; `accrueCommission` on Fully Paid/Completed; `payDealerCommission`. Relational `commissions.status` string no enum in model; `FinanceController` returns. No canonical status map. 
**Void/delete.** `voided` bool vs `voided_at`; `deletedAt` vs `deleted_at`. No hard delete policy unified.

## 5. Financial calculation differences
- **Legacy frontend `AppContext`**: `dealMoneyOf` + `paymentEntries`, `impliedStatusByPayment`, `validatePayment`; `commission` `accrueCommission`; `payDealerCommission`. `remainingBalancePKR`/`balancePKR` output; `dealAmountPKR` aliases. Frontend can `allowOverpay` if `approve_transactions`. Legacy workspace itself does not recalc. 
- **Relational `FinanceController`**: `agreementAmountPKR` integer, advance integer, remaining integer; `totalPaid` `transaction_payments`; `recalculateStatus`; **overpayment reject**, refund negative + invalid refund; `PaymentSchedule`. `commission` separate. 
- **`TransactionController`**: remaining `agreement-advance`, not totalPaid; no `transaction_payments` created in its store; differs `FinanceController::store`. 
- **Status transitions differ** `FinanceController` vs `TransactionController`; no shared domain service. 
- **Commission payout** frontend applies payable accrued; relational `updateCommission` separate. `Transaction::commissionAmountPKR` + `commissions.amount` duplicated; no reconciliation. 
- **Reports** `FinanceController::reports` relational only; legacy `calculateERPFinancials` frontend. No unified. 
**No canonical cutover safe without owner + data.**

## 6. Idempotency strategy (recommended, not implemented)
- **Canonical recommendation:** **relational finance canonical** (`transactions`, `transaction_payments`, `commissions`, `payment_schedules`); legacy `business_records` preserved + read-only historical mirror. **Owner approval required.**
- **IDs:** preserve original IDs where no conflict; `prop_`, `txn-`, `TXN`, etc. Do not renumber deal numbers. Deterministic `canonical_id = sha256(collection|record_id|agency_id)` mapping table `finance_legacy_mapping` (not created). `record_id` + `collection` + `agency_id` unique. 
- **Payments:** `receipt_no` + `reference` + `transaction_id` + `amount` + `received_at` + `recorded_by` dedupe; `idempotency_key` on request. `transaction_payments.receipt_no` unique currently; `Rule::unique`. `insert` + unique catch. No `Idempotency-Key` currently for `storePayment`. Reconciliation replays safe `updateOrCreate` not duplicate. Refunds separate type + reason; no delete.
- **Commissions:** one commission per `transaction_id`+`dealer_id`+`beneficiary_type` if schema enforces; currently not unique. No duplicate `commissionAmountPKR` + `commissions.amount` silent. Partial payouts need append-only `commission_payouts` table (not currently); owner. 
- **Legacy backfill:** read-only dry-run inventory; `BusinessRecord::payload` validation; conflict list; `finance:reconcile` implemented for read-only comparison; no data backfill. `platform:legacy-backfill` currently only `agency_id` ownership, not finance. 

## 7. Duplicate transaction / payment / commission risks
- Legacy `dealNumber` `MONEY_KEYS` + frontend `nextDealNumber`; workspace no `unique` `dealNumber`. Relational `dealNumber` unique; `FinanceController` locked + retry. **Legacy duplicate `dealNumber` not prevented.** `record_id` `collection` unique `business_records`. 
- `dealNumber` `TXN-...` vs `TXN-2026-00N`; UI `TXN-2026-...`; duplicates across stores. 
- `transactions` `id` `tx`, `txn-`, `TXN`; no FK `transaction_payments.transaction_id` DB FK? Later migration `complete_legacy_foreign_keys_and_indexes` likely FK; `agency` correlated; not all historical rows repaired. `transaction_payments` `receipt_no` unique. `commissions` no `unique`. 
- `recordPayment` frontend can append + update; `saveWorkspace` `MERGE`; legacy can replay; no server overpay. `mode=replace` can `deleted_at` soft but audited; `reserved`. `staffPersist` debounce can race. 
- `FinanceController::storePayment` `lockForUpdate`, `receipt_no` unique; but no `Idempotency-Key`; no external `PaymentController` link. `Clerk` no. 
- `TransactionController::store` `dealNumber` lock + retry but **not create payments** + `remaining` advance-only. 
- `Transaction::recalculateStatus` counts `transaction_payments`; `FinanceController::store` created `advance`, etc. `TransactionController` no. 
- `commissions` duplicates `commissionAmountPKR`. 

## 8. Payment and commission reconciliation plan (dry-run; not executed)
Read-only output for each `business_records.collection='transactions'`:
- counts by agency; `record_id`; payload `id`; `dealNumber`; `agency_id`; `propertyId` + `properties` existence + ownership; `sellerName`/`buyerName`; `dealerId` + `dealers` ownership; amount type + finite + min; `status` map; `paymentStatus`; `voided`; `deletedAt`; `approval`; `transactionType`. 
Compare `transactions` relational same `id`/`dealNumber`; totals `sum(payments)` legacy `sum(transaction_payments)`; `commission` sums; duplicates; missing refs; `agency_id` mismatches; unmapped `notes`; `deleted`. 
**Recommendation migration order:** backup + scratch restore; create mapping; **not** drop legacy; create relational in transaction per agency; insert transaction + `transaction_payments` + `commissions`; no silent overpay; preserve `business_records` + `audit_logs`; verify counts/totals/status per row; **no cutover reads until owner + no parallel writes**; then switch `AdminTransactions` to relational API in a separate PR; rollback = leave reads legacy + retain newly created relational history? owner. No executed.

## 9. Tenant ownership rules
- `agency_id` server-derived `AgencyContext`, `RESERVED_KEYS`, not trusted client. Legacy scoped + `syncList`. Relational `agency_id`, `where agency_id`, `findScoped`, `dealerBelongsToAgency`, `Rule::exists` + agency, correlated `payments`, `commissions`, `schedules`. `transaction_payments.agency_id` matches transaction. `commissions`. No cross-agency. **`TransactionController::store` `Rule::exists('properties','id')->where agency_id`. `FinanceController` nullable property + agency.** `Transaction::businessRecord` no extra agency check on `business_records`? relation `record_id`, `collection`; `Transaction` agency. `WorkspaceController` separate. 
- **`Commission::beneficiary`** no agency filter inside model but controller scoped. `dealer`. no. 
- Legacy `business_records` can have null agency; no auto merge. `platform:legacy-backfill`. 

## 10. Safe backfill / rollback / tests required before cutover
**Backfill:** dry-run, no live; verified encrypted backup + scratch; idempotent; preserve old; no `migrate:fresh`, `db:wipe`, `DROP`, no delete; audit; lock; agency. `mode=replace` not. 
**Rollback:** keep `business_records`; do not read legacy as source after cutover until verified; rollback feature flag to legacy read; no reverse data delete; reconcile new rows; no `git` force. 
**Tests required:** mapping unit; counts; totals; status; `paymentStatus`; commission; void; `deleted`; `agency`; `RESERVED`; `mode=replace`; `record_id` conflict; `receipt_no`; `Rule::unique`; `Idempotency`; concurrency `lockForUpdate`; race `recordPayment`; `recalculateStatus`; `transaction_payments` + `commissions` atomic; `TransactionController` vs `FinanceController` unified; no fake payment `PAYMENTS_ENABLED=false`. Existing `Finance*`, `TransactionFinanceDataIsolation`, `LegacyTransactionIsolation`, `Workspace*`, `PaymentDisabled`, `Phase8`, `FinanceLifecycle`, `FinanceReports`, `FinanceIsolation`, `Property`. **Not enough.**

## 11. Recommended canonical source + owner decision
**Recommendation:** canonical **relational** `transactions` + `transaction_payments` + `commissions` + `payment_schedules`, with `business_records` preserved legacy mirror/read-only; **single writer `FinanceController`**; unify `TransactionController`/`Transaction::recalculateStatus`; migrate AdminTransactions; no parallel writes. 
**Alternative owner option:** declare legacy `business_records` canonical, make relational `FinanceController` read-only mirror, no dual writes. **Not selected because `MONEY_KEYS` no overpayment + no FK + `TransactionController` separate + relational enterprise already robust.** 
**Owner approval required:** choose source; approve schema/field mapping/status mapping; `commission` partial payout; `transactionType Rent/Purchase/Transfer`; `overpay`; `void/delete`; `receipt_no`; `dealNumber`; backfill; no payments; schedule. **No silent cutover.** 
**Current `PENDING OWNER DECISION`; no production claim.**

## 2026-12-05 read-only reconciliation tooling (implemented, not applied)
`php artisan finance:reconcile [--agency=] [--collection=transactions|payments|commissions] [--format=table|json]`.
`App\Console\Commands\FinanceReconciliationCommand`. **Read-only dry-run; no `--apply`; `applied=false`; `writes=0`.** Compares legacy `business_records` `transactions`/`payments`/`commissions` with `transactions`, `transaction_payments`, `commissions`, `payment_schedules`. Reports `legacy`, `matched`, `would_insert`, `conflicted`, `rejected`, `would_insert_ids`, `conflicts`, `rejects`, `unknown_unmapped_fields`, `unknown_unmapped_statuses`. Does not print payload/secrets/sensitive; no financial record changed; no `migrate:fresh`; no cutover. Unknown field/status not mapped; amounts checked where both sides present; `agency_id` match; `dealNumber`, `receipt_no`, `id`, `transaction_id`; duplicate `dealNumber`/`receipt`; `missing property`, `missing names`, invalid amount rejected. `payment_schedules` counted but not auto-mapped from legacy. 
**Test `FinanceReconciliationTest`** uses isolated DB, verifies no before/after count change, read-only, repeat/idempotent stable findings, conflict/reject/would_insert/unknown. Focused **1 passed / 23 assertions**. Actual owner cutover still `BLOCKED` + `PENDING OWNER DECISION`. No output on failed test until notification; no claim. 