# PHASE 10.9 — Regression and Final Rerun Evidence

**Date:** 2026-11-28  
**Branch:** `audit/kilocode-phase-10-comprehensive-qa` @ `1a899db`

---

## Regression executed

| Command | Result |
|---------|--------|
| `cd backend && php artisan test --filter="FinanceReportsTest"` (phase10, pure main) | **2 failed, 2 passed** — FK `transactions_property_fk` violation |

## Final rerun status

- Focused regression: executed (defect reproduced).
- Full backend suite final green run: PENDING (tool time-cap limited execution).
- Frontend re-run: PENDING in phase10-worktree.
- Browser re-run: NOT TESTED.

## Remaining failures list

1. `FinanceReportsTest` FK failures (pure main).
2. `DatabaseSchemaContractTest` `projects.location` missing column.
3. CRM CSV export scope/formula (2).
4. Finance cross-agency isolation (1).

## Status

**IN PROGRESS**.
