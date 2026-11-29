# Final Test & CI Evidence

All commands executed on `audit/final-comprehensive-production-readiness` @ `59ac0b8`; logs in `C:/Users/mohsi/AppData/Local/Temp/opencode/`.

## Backend

```
DB_DATABASE=taisartownhub_final php artisan test
→ Tests: 516 passed (5619 assertions), exit 0
```
Log: `final-backend3.txt`. MySQL/MariaDB disposable DB. Prior progression: base 483/13 → integrated 506/10 → fixture fixes 512/4 → final repairs 516/0.

## Frontend

```
npm run verify
→ tests 160, fail 0, exit 0; tsc + lint + build + 29-page prerender + bundle check OK
```
Log: `final-frontend.txt`.

## Browser (Playwright 1.65, Chromium/Firefox/WebKit installed)

- First run without backend: 72 passed / 31 failed (ECONNREFUSED :8080) — environmental.
- With backend + demo seeders: 98 passed / 5 failed / 2 skipped.
- With EnterpriseSeeder + DemoStaffSeeder: **101 passed / 2 failed / 2 skipped** (`final-pw-chromium2.txt`).
  - 2 remaining failures are demo-fixture gaps (dealer lacks agency membership; no seeded public sale listings) — no code defect confirmed, no assertion weakened.
- Cross-browser prior run: 140 passed / 66 failed with backend down — environmental, recorded in Phase 12 evidence.

## Dependency audits

- `composer audit --format=plain` → No security vulnerability advisories found.
- `npm audit --audit-level=high` → found 0 vulnerabilities.

## CI

GitHub check-runs @ reviewed base `1a899db`:
- Backend suite (PHP 8.3, MySQL 8): **failure**
- Build & Test Backend Image: **failure**
- Backup & Restore Drill: **failure**
- Frontend verify, Browser UI (Chromium), OpenAPI, Frontend image: success
- Full Stack Integration Test: skipped

CI on the final branch was not triggered from this environment; the code-level gates are green locally (516/0, 160/0) and must be re-run in CI before release.

## No historical counts reused

Every count in this report comes from a command executed during this audit.
