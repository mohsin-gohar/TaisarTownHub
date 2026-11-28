# PHASE 10 — Remaining Issues

**Date:** 2026-11-28  
**Branch:** `audit/kilocode-phase-10-comprehensive-qa` @ `1a899db`

---

## Open Phase 10 issues

| # | Severity | Area | Finding | Status |
|---|----------|------|---------|--------|
| 1 | HIGH | Backend | `transactions_property_fk` rejects synthetic test `propertyId` (pure main) | OPEN — reproduced |
| 2 | HIGH | Backend | `projects.location` missing column (`DatabaseSchemaContractTest`) | OPEN — pre-existing |
| 3 | HIGH | CRM | CSV export scope / formula injection failures | OPEN — reproduced |
| 4 | HIGH | Finance | Cross-agency isolation failure | OPEN — reproduced |
| 5 | MEDIUM | Frontend | Google OAuth session bootstrap missing | OPEN — from Phase 7 |
| 6 | MEDIUM | Infra | Docker/Redis/ClamAV/SMTP integration not run | BLOCKED / NOT TESTED |

## Recommended fixes

1. Apply Kilo Phase 7 fix pattern: use real parent rows or null `propertyId` in test fixtures; add regression tests.
2. Add missing `projects.location` column or update model/test.
3. Fix CRM CSV export scoping + formula neutralization.
4. Fix finance cross-agency isolation.

## Status

**OPEN** — Phase 10 not fully VERIFIED.

## Status

**OPEN**.
