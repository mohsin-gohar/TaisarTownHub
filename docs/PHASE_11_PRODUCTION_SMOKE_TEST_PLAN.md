# Phase 11.9 — Production Smoke-Test & Acceptance Plan

Status: **PREPARED — NOT RUN AGAINST PRODUCTION**

## Precondition

Owner authorization must exist before any production test. Until then, these are run only against local/staging.

## Smoke cases (expected result / failure condition)

| # | Area | Check | Expected | Failure condition |
|---|------|-------|----------|-------------------|
| 1 | Health | `GET /api/health` | 200, `status=healthy`, DB connected, integrations explicit | 503 or misleading healthy when deps unavailable |
| 2 | DB | `php artisan migrate:status` | all Ran | pending migrations |
| 3 | Auth | login/logout with valid test account | token issued; logout revokes token | token issued before MFA; logout no-op |
| 4 | MFA | MFA-enabled account login | challenge, no token | token bypass |
| 5 | Marketplace | public property list/detail | 200, sale-only, no private fields | private price/notes exposed |
| 6 | Search | property filters/pagination | bounded results | unbounded query |
| 7 | Agency dashboard | owner login → scoped metrics | agency-only data | cross-agency totals |
| 8 | Staff | manager cannot grant unheld permission | 403/422 | escalation |
| 9 | CRM | leads list/assignment scoped | 200 own agency | cross-agency lead |
| 10 | Finance | manual payment + receipt duplicate | 201 then 422 | duplicate ledger entry |
| 11 | Vault | upload/download with authorization | 200; cross-agency 404 | tenant leak |
| 12 | ClamAV | clean/infected/unavailable fake or real daemon | fail-closed | unavailable reported clean |
| 13 | Queue | notification job + `failed_jobs` recording | job completes/failure visible | silent success |
| 14 | Scheduler | dry-run alert/purge commands | 0, no destructive action | data deleted |
| 15 | SMTP | if enabled, real test email | delivered | logged as success without delivery |
| 16 | Maps | public map locations | 200 | broken route |
| 17 | Audit | admin can read audit logs; owner cannot platform-wide | 200 / 403 | unauthorized exposure |

## Non-actions

No smoke test executed against production. Local validation only (see `PHASE_11_TEST_EVIDENCE.md`). A local/staging pass is never described as production verification.
