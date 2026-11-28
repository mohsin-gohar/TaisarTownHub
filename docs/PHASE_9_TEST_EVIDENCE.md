# Phase 9 — Test Evidence

Branch: `audit/phase-9-integrations-background-processing`
Base: Phase 8 @ `24d96b5`
Date: 2026-11-29

## Environment

- Dedicated worktree `C:/Users/mohsi/AppData/Local/Temp/opencode/phase9-worktree`
- Fresh `composer install` + `npm ci` in worktree (no junction — avoids realpath class-loading bug seen in Phase 8)
- Test DB `taisartownhub_phase9` (MySQL/MariaDB, port 3306), isolated from other agents
- `.env` copied from main repo (gitignored, not committed)

## Backend

| Command | Result | Exit |
|---------|--------|------|
| `php artisan test --filter="Phase9IntegrationsTest\|MalwareScanningTest"` | 19 passed, 78 assertions | 0 |
| `php artisan test` (full) | 503 passed, 10 failed, 5223 assertions | 2 |
| `composer audit --format=plain` | No advisories | 0 |

Logs: `C:/Users/mohsi/AppData/Local/Temp/opencode/phase9-full.txt`

### Full-suite failures (10, identical to Phase 8 baseline)

`AdminStaffSubscriptionTest` (2), `BookingConcurrencyTest` (2), `DatabaseSchemaContractTest` (1), `FinanceIsolationTest` (1), `FinanceReportsTest` (2), `LegacyTransactionIsolationTest` (1), `LegacyUnownedDataHandlingTest` (1). Pre-existing FK-fixture/precision/schema issues documented in PR #37; not introduced by Phase 9; not weakened/skipped.

### Focused tests added/modified

| Test | Result |
|------|--------|
| `Phase9IntegrationsTest::test_health_endpoint_reports_explicit_integration_status_without_secrets` | PASS |
| `test_health_endpoint_reports_degraded_when_database_is_unavailable` | PASS |
| `test_queue_and_cache_use_configured_shared_friendly_drivers` | PASS |
| `test_saved_search_alerts_dry_run_is_safe_and_repeatable` | PASS |
| `test_quarantine_purge_dry_run_is_safe` | PASS |
| `test_google_callback_with_invalid_state_is_rejected_without_provider_call` | PASS |
| `test_google_redirect_reports_disabled_when_credentials_missing` | PASS (fixed GET route usage) |
| `MalwareScanningTest::test_reply_without_nul_terminator_is_never_reported_as_clean` | PASS |

## Frontend

| Command | Result | Exit |
|---------|--------|------|
| `npm run verify` (tsc + 160 tests + build + 29-page prerender + bundle check) | 160 tests, 0 failures | 0 |
| `npm audit --audit-level=high` | 0 vulnerabilities | 0 |

Log: `C:/Users/mohsi/AppData/Local/Temp/opencode/phase9-frontend.txt`

## Real vs mocked breakdown

| Category | Tests | Real service? |
|----------|-------|---------------|
| Malware INSTREAM | `MalwareScanningTest` (fake clamd over real TCP socket) | NO — fake daemon, real protocol framing |
| Google OAuth | `GoogleOAuthTest` (21) + 2 new | NO — Socialite mocked |
| SMTP | health/config tests only | NO — no real delivery (`MAIL_MAILER=log`) |
| Redis | config-level test only | NO — no server/extension |
| Queue | config/notification properties | NO — no live worker process |
| Scheduler | dry-run commands | NO destructive operation executed |
| Health | real HTTP against app + DB failure simulation | LOCAL app only |

## Not tested / blocked

Docker multi-replica, real ClamAV signatures, real SMTP delivery, real Google account, Redis server/locks, live cron overlap, real backup restore drill — see `PHASE_9_REMAINING_ISSUES.md`.
