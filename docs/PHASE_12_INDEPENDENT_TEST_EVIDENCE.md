# Phase 12 — Independent Test Evidence

All results below were produced in this review; no historical counts reused.

## Environment

- Worktree `C:/Users/mohsi/AppData/Local/Temp/opencode/phase12-worktree` from `origin/main` @ `1a899db`.
- Fresh `composer install`, `npm ci`.
- Disposable MySQL DB `taisartownhub_phase12`; backend `php artisan serve --host=127.0.0.1 --port=8080` for browser runs.

## Backend

```
DB_DATABASE=taisartownhub_phase12 php artisan test
→ Tests: 13 failed, 483 passed (5104 assertions), exit 2
```
Log: `phase12-backend.txt`

Failures (exact): AdminStaffSubscriptionTest ×2, BookingConcurrencyTest ×2, CrmLeadsTest ×2, DatabaseSchemaContractTest ×1, FinanceIsolationTest ×1, FinanceReportsTest ×2, LegacyTransactionIsolationTest ×1, LegacyUnownedDataHandlingTest ×1, TransactionFinanceDataIsolationTest ×1.

- The 3 Phase 7 failures reproduce on base: CSV tests (`getContent()` on `StreamedResponse`), finance cross-agency (pre-created token cache). Both fixed only on unmerged branches (verified by `git show`: base uses `getContent()`, Phase 8 uses `streamedContent()`).
- Source inspection on base confirms 4 unmerged P1 fixes absent: ClamAV fread fail-closed, SecureFileStore write checks, role delegation helper, inquiry cross-agency guard.

## Frontend

```
npm run verify → exit 0
tests 160, fail 0; tsc, lint, build, 29-page prerender, bundle check OK
```
Log: `phase12-frontend.txt`

## Browser (Playwright 1.65, Chromium/Firefox/WebKit installed)

| Command | Result | Interpretation |
|---------|--------|----------------|
| `npx playwright test` (no backend) | 72 passed, 31 failed | 29 ECONNREFUSED :8080 → environmental |
| `npx playwright test` (backend up, fresh DB) | 84 passed, 19 failed, 2 skipped | 34 "API login failed: 422" → missing seeded demo users (fixture), not code defect |
| `npx playwright test --config=playwright.cross-browser.config.ts` | see log `phase12-pw-cross.txt` | public-marketplace smoke on Firefox/WebKit |

No browser pass claimed where the suite did not execute successfully.

## Security / audits

- `composer audit --format=plain` → No security vulnerability advisories found.
- `npm audit --audit-level=high` → found 0 vulnerabilities.
- Secret scan → only `.env.example` tracked; no hardcoded secrets in app/config/src.

## CI (GitHub API check-runs @ `1a899db`)

| Check | Conclusion |
|-------|------------|
| Backend suite (PHP 8.3, MySQL 8) | **failure** |
| Build & Test Backend Image | **failure** |
| Backup & Restore Drill (MySQL 8) | **failure** |
| Frontend verify (Node 22) | success |
| Browser UI regression (Chromium) | success |
| OpenAPI spec parses | success |
| Build & Test Frontend Image | success |
| Full Stack Integration Test | skipped |

CI is RED on the reviewed baseline. A deployment gate cannot be satisfied from this snapshot.
