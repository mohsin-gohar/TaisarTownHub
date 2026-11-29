# Final Database & Tenant Integrity Audit

## Schema / migrations

- 58 migrations applied cleanly to disposable MySQL (`taisartownhub_final`), exit 0.
- `2026_11_28_000002_complete_legacy_foreign_keys_and_indexes.php` refuses to proceed on orphaned legacy references (no silent data loss).
- `Project` model fillable/casts aligned to actual `projects` columns (FIN-01).
- 10 historical FK-fixture failures resolved with real/nullable FKs from reviewed gap-closure branch; Windows-only package and log artifact excluded.

## Tenant integrity

- Agency context resolved from active memberships in `AgencyContext` middleware (never request body).
- `FinanceController::findScoped()`, `PropertyController::forAgency()`, `SupportController::findVisible()`, `DocumentController::findScoped()` enforce read/write scoping.
- `Transaction` relationships include agency-consistency `whereHas` guards so a valid FK to a parent in another agency cannot leak child rows.
- `InquiryController` cross-agency guard integrated.
- Cross-agency tests pass in full suite (CRM, finance, documents, workspace).

## Financial ledger

- Integer minor-unit comparisons; `decimal(14,2)`.
- Payment ≤ balance; refunds ≤ collected; voided deals reject payments; duplicate `receipt_no` → 422.
- Schedules in transaction with parent lock; media sale atomic.

## Blocked

Production DB provisioning, production migration execution, least-privilege app user — owner approval required. Local evidence only.
