# Phase 9 — Remaining Issues

Branch: `audit/phase-9-integrations-background-processing`
Date: 2026-11-29

## Fixed in this branch

1. P1 ClamAV incomplete-stream `fread()===false → break` (re-applied; ancestry gap) — FIXED_AND_VERIFIED
2. P1 ClamAV reply-read failure → break (re-applied) — FIXED_AND_VERIFIED
3. P1 ClamAV reply without NUL terminator accepted as clean — FIXED_AND_VERIFIED (new test)
4. P1 SecureFileStore unchecked writes / source-before-destination delete (re-applied) — FIXED_AND_VERIFIED
5. P2 Health endpoint implied disabled integrations healthy — FIXED_AND_VERIFIED
6. P2 `vault:purge-quarantine` no dry-run — FIXED_AND_VERIFIED

## Ancestry gaps (documented, NOT fixed here — out of Phase 9 scope)

This branch descends from Phase 8 (origin/main based). It does **not** include unmerged OpenCode critical repairs on `fix/critical-security-integrity-repairs` @ `8f461da`:
- `AgencyStaffController` custom/system role delegation checks (P1)
- `InquiryController` unscoped tenant-query guard (P1)
- `AgencyPromotionService` transaction locks (P1)
- `MediaController::sell()` row lock (P1)
- `FinanceController::storeSchedules()` transaction (P1)
- `Role/Sector/Block` SoftDeletes

Owner must integrate those branches deliberately; this work does not merge them. ClamAV and SecureFileStore gaps were in Phase 9 scope and were re-applied.

## External blockers (BLOCKED)

| Item | Reason | Owner/dependency |
|------|--------|------------------|
| Real SMTP delivery | `MAIL_MAILER=log`, no authorized SMTP account | Provision SMTP credentials |
| Real Redis | No `redis-server` binary, no `phpredis` extension | Provision Redis + extension |
| Real ClamAV daemon/signatures | No `clamd`/`clamscan` installed | Provision daemon + signatures |
| Docker / multi-replica | No Docker daemon | Provision Docker + shared storage |
| Real Google OAuth | No authorized Google client/account | Provision OAuth client |
| External alert delivery | No monitoring account | Provision monitoring |
| Off-site backup target | No authorized remote target | Provision encrypted storage |

## NOT TESTED

- Live queue worker / retry timing / restart recovery
- Live cron overlap
- Real backup+restore drill
- Browser E2E (no live Playwright session)
- Real provider payment webhooks (DISABLED by business decision)

## Multi-replica design gap

Private vault uses instance-local disk (`storage/app/private`). Shared storage must be provisioned before running >1 backend replica. See `PHASE_9_MULTI_REPLICA_AUDIT.md`.

## Phase 7 / Phase 8 status (not claimed passed)

- Phase 7 OpenCode @ `0177b62`: PARTIALLY VERIFIED
- Phase 8 @ `24d96b5`: PARTIALLY VERIFIED
- Neither merged; both preserved.

## Verdict

**PHASE 9 PARTIALLY VERIFIED** — all enabled in-repository integration paths reviewed; four real defects fixed with regression tests; explicit disabled/unavailable statuses in health and disabled-integrations audit. Real external services remain BLOCKED/DISABLED with owners recorded; no fake success; no 100% claim.
