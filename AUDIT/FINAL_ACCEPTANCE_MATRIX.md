# FINAL_ACCEPTANCE_MATRIX

Status vocabulary: `REVIEWED`, `PASS`, `FIXED`, `BLOCKED`, `PENDING OWNER DECISION`, `NOT TESTED`.

## Verified in this session (local, isolated)

| Check | Command / evidence | Status | Result |
|---|---|---|---|
| Backend full suite | `php artisan test` (DB_CONNECTION=mysql, DB_PORT=3307, DB_DATABASE=taisartownhub_test, empty test password, test-only APP_KEY) | `PASS` | **645 passed / 6833 assertions**; 0 failed. No `migrate:fresh`, no production DB. |
| Backend property lifecycle | `php artisan test --filter PropertyLifecycleTest` | `PASS` + `FIXED` | 14 passed incl. restore; ownership/moderation/reapproval/public allowlist. |
| Backend payment gate | `PaymentDisabledGateTest` | `PASS` + `FIXED` | 6 passed / 11 assertions; default off; 503 checkout/verify/invoice/webhooks. |
| Backend gateway logic when enabled in isolation | `PaymentGatewayTest`, `StripeInvoicingTest`, `PaymentConfigurationTest` | `PASS` | signature/idempotency/agency scope/official SDK/template; not live gateway. |
| Frontend typecheck | `npm run lint` (`tsc --noEmit`) | `PASS` | no errors. |
| Frontend tests | `npm run test` | `PASS` | **183** passed. |
| Frontend full verify | `npm run verify` (lint+test+build+check:bundle) | `PASS` | ok. Build not production deploy. |
| `git diff --check` | `git diff --check` | `PASS` | 0. |
| PHP syntax / migrations | via test suite `RefreshDatabase` + lint implicitly | `PASS` | suite runs real migration set. |
| `composer audit` / `npm audit` | not re-run in this session | `NOT TESTED` | previously clean per history; not reverified. |

## Requirements matrix

| Requirement | Evidence | Status |
|---|---|---|
| Source-of-truth: no dual property write | `properties` canonical; `business_records` mirror; workspace excludes `properties`. | `FIXED` |
| Property CRUD persisted | POST/PATCH/DELETE/restore + DB assertions + UI. | `FIXED` |
| Legacy `BusinessRecord` preserved, not deleted | no forceDelete/destructive SQL; `updateOrCreate`; soft delete; `platform:legacy-backfill`. | `PASS` |
| Legacy property reconciliation idempotent | mirror idempotent. **Legacy-only promotion not implemented.** | `FIXED` + `PENDING` |
| **Finance canonical source** | conflict documented. | `PENDING OWNER DECISION` |
| Finance data preserved | no finance deletion; relational + legacy kept. | `PASS` |
| Finance one source / block parallel writes / consistency tests | not implemented safely. | `PENDING OWNER DECISION` |
| Payments off by default + server gate | `PAYMENTS_ENABLED=false`, 503. | `FIXED` + `PASS` |
| No payment enabled/purchased | no keys; no live call. | `PASS`; online `PENDING OWNER DECISION` |
| Hide checkout UI in production | no checkout UI; payment UI not shown; admin subscription has no pay button. | `REVIEWED` |
| API production fallback same-origin `https://taisartownhub.com/api` | `/api`; no `api.taisartownhub.com` fallback; prod template `https://taisartownhub.com/api`. | `FIXED` + `PASS` |
| Local/Docker support | local `http://127.0.0.1:8080/api`; `VITE_API_URL=/api` honored; `APP_API_PREFIX` docs; no change. | `REVIEWED` |
| No wildcard CORS | `CORS_ALLOWED_ORIGINS` exact; no `*`. | `REVIEWED`; **not re-tested live** |
| Agency-first public scope | Agencies + Listings; `/properties` agency sale listings; old project redirects; `/admin/properties`. | `FIXED` + `REVIEWED`; `NOT TESTED` e2e |
| Preserve data + old URL redirects | no delete; `/properties`, `/agencies`, `/projects`→sale, `/project-detail`→sale; `/admin`. | `PASS` source; `NOT TESTED` live |
| Every visible button advertised op | new buttons wired; no new dead; full audit not exhaustive. | `FIXED`; `PENDING` full |
| Demo data safe | `PUBLIC_DEMO_DATA` blocks writes; production template false; `NOT TESTED`. | `REVIEWED` |
| No D1 / second DB / no `eventshub.site` / no VPS | no change. | `PASS` |
| No `migrate:fresh`/`db:wipe`/`DROP DATABASE`/destructive SQL | no. | `PASS` |
| No production restore/deploy / no customer deletion | no. | `PASS` |
| No `APP_KEY` read/print/regenerate/change | no. | `PASS` |
| No secrets in chat/logs/reports/Git | no. | `PASS` source review |
| Backup `.env` before changes | **not needed; `.env` not changed.** | `PASS` |
| Keep `MALWARE_SCAN_ENABLED=true` `MALWARE_SCAN_FAIL_CLOSED=true` `FILE_VAULT_ENCRYPTION=true` `MALWARE_SCANNER=clamav` `AGENCY_DOCUMENTS_DISK=documents` | production template; not changing actual `.env`. | `REVIEWED`; prod **NOT TESTED** |
| Private R2 only | target; `documents` local; `r2` optional private. **not enabled**. | `BLOCKED` no R2 |
| Separate private ClamAV only | code; **not running**. | `BLOCKED` |
| No fake scanner/R2 success; no unscanned clean | no. | `PASS` |
| Artifacts created | `AUDIT/FILE_BY_FILE_LEDGER.md`, `FINAL_FUNCTIONAL_GAP_REPORT.md`, `DATA_PERSISTENCE_SOURCE_OF_TRUTH.md`, `ENVIRONMENT_AND_DOCUMENTATION_RECONCILIATION.md`, `FINAL_ACCEPTANCE_MATRIX.md`. | `FIXED` |
| Canonical completion report updated | appended correction; honest. | `FIXED` |
| Safe fast-forward push | **not pushed in this session**; not authorized. | `NOT TESTED`/`PENDING` |
| Production deploy | **not performed; not authorized.** | `NOT TESTED` + `BLOCKED` |
| Real R2 / ClamAV / payment matrix | not available. | `BLOCKED` |
| Exhaustive re-read every file | not done. | `NOT TESTED` |

## Blocked external dependencies
- **R2:** no private bucket credentials / authorized dashboard; `r2:smoke` cannot verify; no real byte backup/recovery proof.
- **ClamAV:** no separate private scanner host/TLS/secrets; production `proc_open` not claimed; no real clean/EICAR/outage/HMAC matrix.
- **Production:** no authorized deploy; current production not verified; not claiming readiness.
- **Payments:** no keys; owner decision; gateway off.
- **Finance canonical:** owner decision + migration.
