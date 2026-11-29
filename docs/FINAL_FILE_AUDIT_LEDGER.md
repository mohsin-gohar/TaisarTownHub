# Final File Audit Ledger

Snapshot: `1a899db` base, `59ac0b8` final. Exact `git ls-files` counts.

| Category | Total | Reviewed | Source-verified | Runtime-tested | Notes |
|----------|-------|----------|-----------------|----------------|-------|
| All tracked files | 690 | inventory + key files | partial | partial | includes 129 docs |
| Backend PHP (`app/**`) | 118 | controllers/services/models/middleware | partial | via 516 tests | 4 files changed in final pass |
| Controllers | 32 | 6 admin + core API | partial | via suite | — |
| Models | 47 | User, Transaction, Project, relationships | partial | via suite | Project fixed |
| Services | 7 | ClamAVScanner, SecureFileStore | yes | fake-clamd prior | real daemon BLOCKED |
| Middleware | 5 | AgencyContext | yes | via suite | — |
| Migrations | 58 | list + destructive scan + key files | yes | 58/58 local | production NOT run |
| Backend tests | 74 | full suite executed | yes | **516 passed** | +7 new tests from phases 8/9 |
| Frontend ts/tsx | 129 | key config/App/CMS | partial | 160 tests | — |
| Frontend tsx components | 79 | admin components | partial | browser | 2 fixture failures |
| Docs | 129 (111 PHASE + KILOCODE + FINAL) | all preserved | yes | — | conflicting Phase 7 doc merged |
| API routes | 203 | registered + key routes | partial | via tests | — |
| SEO routes | 17 | config/seo.ts | yes | 29 prerendered | — |
| Permission catalog | 78 | Permissions.php | yes | via RBAC tests | — |

## Ledger reconciliation

- Phase 7–12 doc sets were absent on `main` and are now integrated from their reviewed branches.
- `PHASE_7_REMAINING_ISSUES.md` had two contradictory versions (Kilocode OPEN vs OpenCode PARTIALLY VERIFIED); both retained in a merged document with an integrator note. Nothing deleted.
- Windows-only package and large test-log artifact from the gap-closure cherry-pick were intentionally excluded to protect Linux CI.
