# Test Evidence

**Date:** 2026-12-01  
**Branch:** `repair/complete-audit-20261201` @ `f5336e5016136df853fc31aab6299019f4419bef`

| Scope | Command | Result | Passed | Failed | Skipped | Notes |
|---|---|---:|---:|---:|---:|---|
| Frontend lint | `cd frontend && npm run lint` | PASS | n/a | 0 | 0 | `tsc --noEmit` |
| Frontend tests | `cd frontend && npm run test` | PASS | 177 | 0 | 0 | 10 suites, includes `privacyPolicy.test.ts` |
| Frontend build/prerender | `cd frontend && npm run build` | PASS | n/a | 0 | 0 | Vite build + prerender:seo; privacy-policy pages generated; sitemap 11 URLs |
| Backend targeted (after fix) | `cd backend && php artisan test --filter=AdminStaffSubscriptionTest` | PASS | 21 | 0 | 0 | 136 assertions |
| Backend full suite | `cd backend && php artisan test` | **PASS** | 525 | 0 | 0 | 5711 assertions, Duration 178.09s. Ran after APP_API_PREFIX routing fix on disposable/local MySQL test DB configured by environment. |
| Backend route list | `cd backend && php artisan route:list --json` | PASS | n/a | 0 | 0 | Used for API route inspection |
| Playwright/E2E Chromium | not run | NOT RUN | - | - | - | No browser automation executed in this pass |
| Playwright Firefox/WebKit | not run | NOT RUN | - | - | - | Not executed |
| Docker CI/build/health | not run | NOT RUN | - | - | - | Not executed |
| Backup/restore drill | not run | NOT RUN | - | - | - | Not executed |
| MySQL CI workflow | not run locally | NOT RUN | - | - | - | CI workflow exists; not executed in this CLI pass |

## Repair affecting tests
- Added `APP_API_PREFIX` env in `backend/phpunit.xml` (`api`) and made `backend/bootstrap/app.php` read `env('APP_API_PREFIX', '')`. This aligns direct Laravel test HTTP calls (`/api/...`) with Hostinger apiPrefix='' deployment strategy. Regression verified by AdminStaffSubscriptionTest passing.
