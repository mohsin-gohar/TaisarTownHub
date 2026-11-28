# Phase 12 — Route / Page / Control / Role Coverage

Baseline: `origin/main` @ `1a899db`.

| Dimension | Exact count | Coverage |
|-----------|-------------|----------|
| API routes (`routes/api_definitions.php`, `Route::` calls) | 203 | All registered; key admin/finance/auth/tenant routes source-inspected; runtime subset via 483 passing tests |
| Frontend `tsx` components | 79 | Key pages (admin, CMS, App) inspected; 160 unit tests + browser suites exercised subset |
| SEO/pages (`frontend/src/config/seo.ts`) | 17 | All defined; 29 pages prerendered by `npm run verify` |
| Admin components | 33 | Inspected by name + key files (CMS, Dashboard, Layout); browser admin journey blocked by seeded fixtures |
| Permission catalog entries | 78 | Catalog + RBAC gates inspected; role-delegation defect found on base (fix unmerged) |
| Roles | 7 system agency roles + platform roles | Grants table inspected; runtime RBAC tests pass except unmerged escalation tests |

## Route-level security verification (base)

- Admin routes: `auth:sanctum` + controller `requirePermission` gates — VERIFIED by source.
- Tenant-scoped reads: `findScoped`/`forAgency`/`findVisible` where implemented — VERIFIED by source + tests.
- **Known gap on base**: `InquiryController` lacks the `isCrossAgency` guard present on unmerged repair branches.
- **Known gap on base**: `AgencyStaffController` lacks `delegatablePermissions()`.

## Control coverage

Forms/interactive controls inspected: AdminCMS save, admin filters, property/media forms, CRM export. Full click-through for every control **NOT TESTED** (no seeded demo accounts during browser run).

## Browser runs (independent)

| Run | Result |
|-----|--------|
| Chromium, backend not running | 72 passed, 31 failed (ECONNREFUSED) |
| Chromium, backend running (fresh disposable DB, no seed) | 84 passed, 19 failed (login 422 — missing demo users), 2 skipped |
| Firefox + WebKit | see `PHASE_12_INDEPENDENT_TEST_EVIDENCE.md` |

Browser pass is not claimed where the suite did not execute or where fixtures were absent.
