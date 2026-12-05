# FINAL_FUNCTIONAL_GAP_REPORT

Status vocabulary only: `REVIEWED`, `PASS`, `FIXED`, `BLOCKED`, `PENDING OWNER DECISION`, `NOT TESTED`. No false readiness. Historical reports are not trusted.

## Fixed in this session (working tree; tests cited)

### Property persistence — `FIXED`
- **Before:** `AppContext.addProperty` only `setProperties`, toasted "saved locally — backend sync not yet wired for properties"; `updateProperty`/`deleteProperty`/`restoreProperty` only mutated local state. `api.submitProperty` existed but unused. No public-property creation form in `AdminProperties`.
- **After:** context property actions are async and call canonical `PropertyController`; no local-only success. `properties` removed from legacy workspace autosave write; server projection re-read + `mapApiProperty`. Duplicate check retained. No false `saved` on API error. `api.createProperty/updateProperty/deleteProperty/restoreProperty`. `AdminProperties` "Add listing" + **Edit** + **Submit for moderation** + Delete + existing Publish/Hide + Refresh + View agencies. Backend `POST /properties`, `PATCH`, `DELETE`, `POST .../restore`, `POST .../visibility`, moderation unchanged.
- **Backend restore added:** `Property::withTrashed()->restore()`, `draft`+`private`, audit, mirror. Route `POST /api/properties/{id}/restore`.
- **Persistence:** relational `properties` canonical; `business_records.properties` mirror; no `forceDelete`, no production restore, no existing/production DB reset. A single `migrate:fresh --seed --force` was used only on a newly created empty isolated E2E DB after checking the schema did not exist; no `db:wipe` or `DROP DATABASE`.
- **Tests:** `PropertyLifecycleTest` 16 incl. new `test_soft_deleted_listing_is_restored_as_private_draft`; full backend **649 passed / 6860 assertions**; frontend `npm run verify` **183** + lint + build + bundle.
- **Not done:** legacy-only `business_records` → `properties` promotion; `APP_KEY` untouched; no production deploy.


### Atomic restore + mirror reliability — FIXED`n- estore() uses DB::transaction + lockForUpdate + ownership re-check + deleted_at/deletedBy + draft/private + PropertyStatusHistory + mirrorToLegacyStore; any transition/mirror failure rolls back. Repeated restore idempotent. mirrorToLegacyStore idempotent, no legacy-as-source, Log::error, rethrows. No silent success. Tests incl. cross-agency/unauthorized/nonexistent/public/rollback/mirror.
### Payments default-off — `FIXED`
- `config/payments.php` `enabled=env('PAYMENTS_ENABLED', false)`. `EnsurePaymentsEnabled` returns **503** `payments_disabled`.
- Applied to `POST /payments/subscription/checkout`, `GET /payments/flutterwave/verify/{tx_ref}`, `POST /payments/invoices/stripe`, `POST /payments/webhook/stripe`, `POST /payments/webhook/flutterwave`. (`GET /payments/invoices/stripe/{invoice}` status read not gated; no mutation.)
- No Stripe/Flutterwave call, subscription change, order, or webhook processing while disabled. No paid gateway enabled/purchased. Checkout UI hidden/absent (no checkout UI exists). `.env.example` + production example `PAYMENTS_ENABLED=false`.
- **Tests:** `PaymentDisabledGateTest` 6 + `PaymentDefaultConfigurationTest` 2; `StripeInvoicingTest` + `PaymentGatewayTest` explicitly enable in isolation; full suite passes.
- **Online payment activation:** `PENDING OWNER DECISION`; keys not set; not tested against live gateway; no fake success.

### Stripe status + independent default — FIXED
- GET /payments/invoices/stripe/{invoice} while PAYMENTS_ENABLED=false does NOT call StripeInvoiceGateway::hostedUrl; no outbound Stripe; no mutation; hosted_invoice_url=null; local authorized fields; ownership/agency checks. PaymentDefaultConfigurationTest proves shipped default off separately; PaymentDisabledGateTest::setUp no longer tautological. Stripe status covered. STRIPE... no secret.
- composer.json no key:generate; no auto migration in composer setup; post-create-project-cmd no migration.
- **Hostinger FIXED:** shared .env.hostinger-shared.example; no Redis; QUEUE=database, CACHE=database, SESSION=database; canonical https://taisartownhub.com/api; GOOGLE_REDIRECT_URI=https://taisartownhub.com/api/auth/google/callback. See AUDIT/HOSTINGER_DEPLOYMENT_READINESS.md, AUDIT/HOSTINGER_DEPLOYMENT_GUIDE.md, AUDIT/HOSTINGER_ROLLBACK_GUIDE.md.
- **Fail-closed scanner defaults FIXED:** MALWARE_SCAN_ENABLED=true, MALWARE_SCAN_FAIL_CLOSED=true, MALWARE_SCANNER=clamav, FILE_VAULT_ENCRYPTION=true. No fake. Production still BLOCKED: no ClamAV scanner host is available.

### API base URL — `FIXED`
- Production fallback `API_BASE_URL = '/api'` (same-origin `https://taisartownhub.com/api` on Hostinger). No `https://api.taisartownhub.com/api` fallback. `VITE_API_URL` can override. Local `http://127.0.0.1:8080/api`. Docker `/api` preserved. `.env.production.example` `VITE_API_URL=https://taisartownhub.com/api`. Backend `APP_URL=https://taisartownhub.com`, `FRONTEND_URL=https://taisartownhub.com`. No wildcard CORS. `eventshub.site` untouched.
- `frontend` `npm run verify` PASS; `git diff --check` PASS. Production serving **NOT TESTED**.

### Agency-first public scope — `FIXED` (navigation)
- `Navbar` public items reordered `Home`, **`Agencies`**, **`Listings`** (`/properties?purpose=sale`), Services, About, Contact. `Footer` same. Search label renamed. Conflicting standalone "Properties marketplace" nav removed/repurposed.
- **Data + old URLs preserved:** `/properties` still works (agency-owned approved sale listings); `/properties/...` property detail; `/agencies/...`; `/projects` & `/project-detail` → `/properties?purpose=sale`; public API forces `listing_purpose='sale'`; rent not exposed. Internal `/admin/properties` ERP retained. `ProjectsListingPage` not removed. Local Chromium E2E covered agency directory/profile, sale listings, legacy project redirect, phase/sector filters; production remains **NOT TESTED**.

### Visible-button rule
- `AdminProperties`: Add listing → `POST /properties`; Publish/Hide → `/visibility`; Delete → `DELETE`; Refresh → reload; View agencies → `/agencies`. `AdminOverview` Add Property → `setAdminTab('properties')`. `AdminTransactions` record/void/payment → context actions (workspace). No new dead buttons. Many other admin buttons **NOT TESTED** individually; a full button-by-button audit is **PENDING**. Demo `PUBLIC_DEMO_DATA` blocks non-GET + shows `tt-demo-blocked`; production mode default `public`/`production`, no demo in prod template. `APP_MODE=demo` explicit only.

## Finance — `PENDING OWNER DECISION` (not safely closed)
- **Conflict:** `AdminTransactions` persists `business_records` transactions/payments/commissions via `/api/workspace`; `FinanceController` + `TransactionController` use `transactions`/`transaction_payments`/`commissions`. Different field names. `FinanceController` APIs `getAgencyTransactions/getAgencyCommissions/getFinanceSummary` exist but current UI does not use them. `api.getAgencyLeads` used by CRM only.
- **Not claimed:** one canonical finance source, idempotent two-way reconciliation, parallel-write blocking. Existing tests `FinanceLifecycleTest`, `FinanceIsolationTest`, `FinanceReportsTest`, `LegacyTransactionIsolationTest`, `TransactionFinanceDataIsolationTest`, `FinanceIsolationTest`, `Phase8PaymentReconciliationTest`, `Workspace*` prove individual paths, not unification. **Data preserved; nothing deleted.**
- **Online payments** separate; disabled by default. No fake payment reconciliation.
- Required decision + migration in `DATA_PERSISTENCE_SOURCE_OF_TRUTH.md`. **PENDING OWNER DECISION**.

## Legacy `BusinessRecord` preservation
- `business_records` never `DELETE`. Property mirror idempotent `updateOrCreate`. `mode=replace` guarded + agency scoped. `platform:legacy-backfill` dry-run + verified-backup `--apply` + rollback journal for **agency stamps**; `platform:legacy-ownership` read-only. Not run in production. **No destructive customer-data deletion.**

## Blocked / not tested
| Item | Status | Note |
|---|---|---|
| Cloudflare R2 private bucket + `r2:smoke` + real byte backup/recovery | `BLOCKED` | No credentials/authorized dashboard. `AGENCY_DOCUMENTS_DISK=documents` kept. `documents` currently local-private; `r2` optional not enabled. No fake R2. |
| Separate private ClamAV remote/clamav + EICAR/clean/outage/HMAC matrix | `BLOCKED` | No scanner host/TLS/secrets. `MALWARE_SCAN_*=true`, `MALWARE_SCANNER=clamav`, `FILE_VAULT_ENCRYPTION=true` required in prod. No unscanned clean. Tests use fake scanner in isolation. |
| Production Hostinger deploy + live `/up` + HTTPS/CORS/CSRF + rollback | `NOT TESTED` (not authorized) | Only Git working tree + local test DB (port 3307) + isolated suite. No production change. |
| Real Stripe/Flutterwave gateway | `PENDING OWNER DECISION` + `BLOCKED` no keys | Gateway off. |
| Cross-browser Playwright on Hostinger | `NOT TESTED` | `npm run verify` local; e2e not run against production. |
| Live MariaDB backup/restore drill | `NOT TESTED` in this session | Existing `PRODUCTION_BACKUP_RESTORE_*` docs not re-verified; no restore run. |
| Full source re-read of every tracked file | `NOT TESTED` for many | Ledger marks `NOT TESTED`; key files `REVIEWED`. |

## Demo data safety — `REVIEWED`
`appMode.ts` `APP_MODE=public` default; `production` real backend; `demo` explicit; `PUBLIC_DEMO_DATA` only `APP_MODE=demo` + `VITE_PUBLIC_DEMO_DATA=true`; `apiFetch` blocks non-GET in `PUBLIC_DEMO_DATA`; `IS_DEMO` gates `readStored`; prod template `VITE_APP_MODE=production`, `VITE_PUBLIC_DEMO_DATA=false`, `VITE_DEMO_PIN=`. Fallback sample agencies `badge='Sample'` and shown only `PUBLIC_DEMO_DATA`. Not end-to-end tested. No production seed data injected.

## Recommended next work (not done)
1. Finance source-of-truth decision + idempotent migration + consistency tests. 2. Legacy-only property promotion. 3. Full button-by-button audit. 4. R2 + ClamAV proof. 5. Production staging + CSRF/CORS + rollback. 6. Cross-browser.

## Files changed in this session
Modified:
- `AUDIT/FILE_BY_FILE_LEDGER.md`
- `TAISARTOWNHUB_FINAL_COMPLETION_REPORT.md`
- `backend/.env.example`, `backend/.env.production.example`
- `backend/app/Http/Controllers/Api/PropertyController.php`
- `backend/bootstrap/app.php`, `backend/routes/api_definitions.php`, `backend/composer.json`
- `backend/tests/Feature/PaymentGatewayTest.php`, `backend/tests/Feature/PropertyLifecycleTest.php`, `backend/tests/Feature/StripeInvoicingTest.php`
- `frontend/.env.example`, `frontend/.env.production.example`
- `frontend/src/components/admin/AdminProperties.tsx`
- `frontend/src/components/common/Navbar.tsx`, `frontend/src/components/common/Footer.tsx`
- `frontend/src/context/AppContext.tsx`, `frontend/src/services/api.ts`

Added:
- `AUDIT/DATA_PERSISTENCE_SOURCE_OF_TRUTH.md`
- `AUDIT/ENVIRONMENT_AND_DOCUMENTATION_RECONCILIATION.md`
- `AUDIT/FINAL_ACCEPTANCE_MATRIX.md`
- `AUDIT/FINAL_FUNCTIONAL_GAP_REPORT.md`
- `backend/app/Http/Middleware/EnsurePaymentsEnabled.php`
- `backend/config/payments.php`
- `backend/tests/Feature/PaymentDisabledGateTest.php`

Current machine diff = `git diff --name-only HEAD` + `git ls-files --others`. Existing user modifications preserved; no reset/clean/force-push; no `.env` written.

## 2026-12-05 addendum
Fresh test evidence in `AUDIT/OPENCODE...`; CORS safe fix; no fake; `PARTIAL`. Remaining as listed. No 100%.