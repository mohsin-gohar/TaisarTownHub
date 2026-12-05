# AUDIT — FINAL SECURITY AUDIT

**No live production security test. No secrets read/printed. No production `.env`. No `APP_KEY`. No payment enabled. No existing/production DB reset. One `migrate:fresh --seed --force` was run only against a newly created empty isolated E2E test database after verifying it did not exist.** Status only `PASS`/`FIXED`/`PARTIAL`/`BLOCKED`/`PENDING OWNER DECISION`/`NOT TESTED`/`FAIL`.

## Evidence
- Full backend suite on newly created isolated MariaDB test database `taisartownhub_dc_test_20261204` (port 3307): **649 passed / 6,860 assertions**. Frontend `npm run verify`: **183 passed**, build/prerender/bundle scan passed. Local Chromium E2E targeted suite: **22 passed**; affected regression spec recheck: **28 passed / 2 expected public-mode skips**. No production test. 
- Security-focused tests in repo: `ZeroTrustRbacMatrixTest`, `TwoAgencyTenantIsolationTest`, `CrossAgencyCapabilitiesTest`, `Workspace*`, `LegacyTransactionIsolationTest`, `TransactionFinanceDataIsolationTest`, `FinanceIsolationTest`, `PaymentDisabledGateTest`, `PaymentGatewayTest`, `StripeInvoicingTest`, `FileVaultSecurityTest`, `RemoteClamAVScannerTest`, `R2ObjectStoreTest`, `SecureFileStoreR2DiskTest`, `CSRF`, `EnsureMfaVerified`, `RateLimit`, `Auth`/`GoogleOAuth` mocked tests. **Not a live scan.**
- `composer validate` PASS. Fresh `composer audit --no-interaction`: **no advisories**. Fresh `npm audit --audit-level=high`: **0 vulnerabilities**. No blind `npm audit fix --force`. 

## `FIXED` in this session
- Property restore **atomic DB transaction**; lock; recheck `assertCanManage`; rollback; clear `deletedAt`; `draft` + `private`; `property_status_history`; `property.restore`; no public before commit. `mirrorToLegacyStore` **rethrows after `Log::error`**; idempotent; canonical not overwritten. 
- Stripe `stripeInvoiceStatus`: payments disabled → no `hostedUrl`/outbound; `hosted_invoice_url=null`; local authorized fields; no mutation. 
- `PaymentDefaultConfigurationTest`: default off not tautological. Stripe status fake `shouldNotReceive`. 
- `PAYMENTS_ENABLED=false`; `EnsurePaymentsEnabled`. 
- `composer.json`: no `key:generate`, no auto migration. 
- **Hostinger shared no Redis**; database cache/session/queue. 
- **Canonical OAuth callback** `https://taisartownhub.com/api/auth/google/callback`. 
- **Fail-closed scanner defaults `enabled=true`, `fail_closed=true`**; `MALWARE_SCANNER=clamav`. production templates require. Tests force disabled only in phpunit. 

## `PASS`/`REVIEWED`
- `APP_DEBUG=false`, no production `.env`. `APP_KEY` untouched. `.env.example` `APP_KEY=`; no `key:generate`. no secrets in reports. 
- `CORS_ALLOWED_ORIGINS` exact; no `*`. `SANCTUM_STATEFUL_DOMAINS`; CSRF `statefulApi`; `X-Agency-Id` server-resolved `AgencyContext`; `RESERVED_KEYS`; `assertCanManage`; `requireAny`. 
- `Payments` no gateway while disabled; no fake settlement. Cash-only unaffected; no payment history deletion. 
- `Property` hidden `purchasePricePKR`, `sellingPricePKR`, `internalNotes`, `pending_changes`; public allowlist; `PublicProperty` type. `check-bundle`. 
- `SecureFileStore`, `FileVaultCrypto`, quarantine, fail-closed, `AGENCY_DOCUMENTS_DISK`, private R2 optional. no public R2. `documents:reconcile`, `storage:reconcile`. no unscanned clean. 
- `Signature` Stripe + Flutterwave + `ClerkWebhookVerifier`; rate limits. 

## `PENDING OWNER DECISION` / `BLOCKED`
- **Finance canonical** conflict. **R2** no creds. **ClamAV** no host. **Production** not tested. **Google OAuth** provider not created. **MariaDB 10.5** not re-measured. **Hostinger CLI** not proven. **Live audit** not run. 
- Legacy `BusinessRecord` preserved; no `forceDelete`, no `mode=replace` unsafe; no auto legacy promotion; no auto finance cutover. `platform:legacy-backfill` dry-run + backup + authorized. 

## `NOT TESTED`
Deep re-read every one of 1,272+ files, full RBAC matrix on target, real malware EICAR, live Stripe/Flutterwave, live Google, live R2, production CORS/CSRF, backup restore, N+1 profiling target. **No `FAIL` claimed without evidence; not `PASS`.**


## Independent E2E re-verification — 2026-12-05

The older full Chromium result (**25 failed / 4 skipped / 88 passed**) above is a historical snapshot and is superseded for the current local working tree by this isolated rerun:

- Full public-mode Chromium suite: `npx playwright test --workers=1` → **115 passed / 2 skipped / 0 failed** (117 total).
- The two skips are presentation-demo agency assertions intentionally disabled in public mode. Their required demo path was separately run with `VITE_APP_MODE=demo`, `VITE_PUBLIC_DEMO_DATA=true`, and an unavailable API origin to exercise the documented frontend-only sample-data fallback: **7/7 passed**.
- Additional focused checks: failed-login rate limiting **1/1 passed** and invalid-token verify-email cold-load **1/1 passed**. The local rate-limit test service used `CACHE_STORE=file`; the default array cache did not persist counters across separate HTTP application boots in this local server topology. No production config or application/test source was changed for this adjustment.
- The full run used the already-migrated isolated local E2E DB `taisartownhub_e2e_20261204_mission` on port 3307. Migration status was inspected read-only. No production DB, production `.env`, secrets, payment provider or live service was accessed.

Final hygiene: `git diff --check` exit 0 (only LF/CRLF normalization warnings); branch HEAD and upstream both `6363ba19eb2c76f08e1d46d721425043103e067c`; 43 existing dirty entries (34 modified, 9 untracked) preserved. No reset/clean/stash/rebase/commit/push/deployment. Production verdict remains **NO-GO** due documented external/owner blockers. This is local browser evidence, not a production penetration test or live deployment sign-off.


## Fresh security re-check - 2026-12-05

- `composer audit --no-interaction`: **no security vulnerability advisories found** (exit 0).
- `npm audit --audit-level=high`: **0 vulnerabilities** (exit 0).
- PHP syntax lint: **8/8 changed PHP implementation/test files clean**.
- No dependency upgrade, package-lock/composer.lock mutation, or security bypass was performed.
- These are local dependency/source checks only; live production penetration testing and database-backed Feature tests remain unverified in this follow-up.

## 2026-12-05 addendum
CORS safe no wildcard + CSRF headers; full suites pass; no live production/R2/ClamAV; no secrets; `NO-GO`.

## 2026-12-05 later finance repair
Nonnegative refund + single subtraction; no overpayment; derived totals; voided/deleted/same-tenant exclusion; commission timestamps/lock; agency scope; workspace RBAC; read-only FK checks. Fresh **656/6926**. `PARTIAL`.