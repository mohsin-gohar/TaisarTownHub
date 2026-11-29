# Final Backend / Frontend Coverage

## Backend

- **516 tests passed, 0 failed, 5619 assertions** (`DB_DATABASE=taisartownhub_final php artisan test`, exit 0).
- 74 test files executed; 7 additional tests from Phases 8/9 integrated (auth matrix, payment reconciliation, Phase 9 integrations, ClamAV truncation).
- Critical areas covered: auth/Sanctum/MFA, RBAC + custom-role delegation, tenant isolation, finance ledger, document vault, ClamAV fail-closed, scheduler dry-runs, OAuth callback/failure, health endpoint.
- Command: log `C:/Users/mohsi/AppData/Local/Temp/opencode/final-backend3.txt`.

## Frontend

- **160 tests passed, 0 failures** (`npm run verify`, exit 0): tsc, ESLint, Vitest, production build, 29-page prerender, bundle privacy check.
- 129 ts/tsx source files, 79 components, 17 SEO routes.
- Command: log `final-frontend.txt`.

## Browser (Playwright 1.65)

- Chromium with seeded backend: **101 passed, 2 failed, 2 skipped** (`final-pw-chromium2.txt`).
- 2 remaining failures are demo-fixture data gaps:
  - `dealer sees only own-deal desks` — dealer demo account has no agency membership, so scoped desks are hidden.
  - `properties page renders exactly the governed public sale listings` — no seeded public sale listings in disposable DB.
  - Both are fixture limitations, not confirmed code defects; no assertion weakened.
- Cross-browser (Firefox/WebKit): prior run recorded 140 passed / 66 failed with backend unavailable (ECONNREFUSED) — environmental, recorded in Phase 12 evidence.

## Security / dependency audits

- `composer audit`: no advisories.
- `npm audit --audit-level=high`: 0 vulnerabilities.
- Secret scan: only `.env.example` tracked; no hardcoded production credentials.
