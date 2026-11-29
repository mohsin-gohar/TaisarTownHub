# Phase 9.4 — Scheduler & Recurring Tasks Audit

Status: **VERIFIED** (task definitions and safe dry-runs; real cron BLOCKED)

## Registered tasks (`backend/routes/console.php`)

| Command | Frequency | Purpose | Overlap protection | Disposition |
|---------|-----------|---------|--------------------|-------------|
| `sanctum:prune-expired --hours=48` | daily | Bound token table | none (idempotent prune) | VERIFIED |
| `queue:prune-failed --hours=168` | weekly | Bound `failed_jobs` | none (idempotent prune) | VERIFIED |
| `saved-searches:send-alerts` | hourly | Email new property matches | `withoutOverlapping()` | VERIFIED |
| `vault:purge-quarantine` | daily | Erase expired quarantine bytes/rows | `withoutOverlapping()` | VERIFIED |

## Findings

| Severity | Finding | Evidence | Disposition |
|----------|---------|----------|-------------|
| — | Saved-search alerts idempotent via per-search `last_run_at`; failures reported and exit code FAILURE | `SendSavedSearchAlerts.php:48-101` | VERIFIED |
| — | Quarantine purge keeps DB rows when physical delete fails (no orphaned sensitive bytes); writes audit record per purge | `PurgeQuarantine.php:49-59,100-112` | VERIFIED |
| — | Retention from `vault.quarantine.retention_days` (default 30), overridable with `--days` | `config/vault.php`, command | VERIFIED |
| — | Timezone/date boundaries use `now()->subDays()` consistently | both commands | VERIFIED |
| — | Cleanup does not delete approved documents or audit evidence | `PurgeQuarantine.php` docblock + filters | VERIFIED |
| P2 | `vault:purge-quarantine` lacked `--dry-run`, so safe verification was impossible | command signature | **FIXED** — added `--dry-run` (reports counts, no deletes) |

## Tests

`Phase9IntegrationsTest`:
- `test_saved_search_alerts_dry_run_is_safe_and_repeatable` — PASS (exit 0, "Would send").
- `test_quarantine_purge_dry_run_is_safe` — PASS (exit 0, no deletes).

## Not tested / blocked

- Real cron/scheduler daemon and overlapping invocation under a live worker — **BLOCKED** (no scheduler process run). Overlap prevention verified from `withoutOverlapping()` registration.
- Destructive purge on real quarantine data — intentionally NOT run.
