# Repair Changelog

**Date:** 2026-12-01

## 2026-12-01 - Backend test routing compatibility (APP_API_PREFIX)

- **Issue:** Feature tests calling `/api/...` returned 404 under `apiPrefix: ''` (Hostinger front-controller prefix strategy). First observed failure: `AdminStaffSubscriptionTest` expecting 422 got 404 for `/api/admin/plans`.
- **Files:** `backend/bootstrap/app.php`, `backend/phpunit.xml`
- **Root cause:** Laravel routes registered without `api` prefix in app routing because Hostinger serves from `/api/index.php`; PHPUnit HTTP tests call Laravel directly and expected `/api/...`.
- **Change:** `apiPrefix` now reads `env('APP_API_PREFIX', '')`; phpunit sets `APP_API_PREFIX=api` for test environment.
- **Regression/verification:** `php artisan test --filter=AdminStaffSubscriptionTest` PASS (21 passed, 136 assertions). Full backend suite started; completion not captured in this pass.
- **Risk:** Low for production default (empty env keeps prior behavior). Verify Hostinger/VPS route behavior before deploy.
