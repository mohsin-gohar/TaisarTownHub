# Production Cron & Queue Verification Guide — TaisarTownHub

**Date:** 2026-12-03  
**Scope:** Repository inspection + Hostinger hPanel verification steps. **No production cron/queue changes made. No execution claimed without evidence.**

## Status legend

- **Completed** — implemented in repository.
- **Verified locally** — exercised in local/simulated tests; not production.
- **Verified on production** — confirmed on live Hostinger production with evidence.
- **Requires credentials** — needs secret/config values not available here.
- **Requires manual dashboard action** — needs Hostinger hPanel/SSH action.
- **Requires external service** — depends on external service.
- **Blocked by hosting limitations** — current hosting cannot satisfy it as-is.

## 1. Repository scheduler/queue architecture (inspected)

| Component | Evidence | Status |
|---|---|---|
| Scheduler tasks | `backend/routes/console.php` registers 4 scheduled commands: `sanctum:prune-expired --hours=48` daily; `queue:prune-failed --hours=168` weekly; `saved-searches:send-alerts` hourly withoutOverlapping; `vault:purge-quarantine` daily withoutOverlapping. | Completed |
| Scheduler check | `php artisan schedule:list` shows 4 tasks locally. `app:production-check` checks scheduled task count and warns if cron not configured. | Verified locally |
| Queue config | `backend/config/queue.php`: default `database`, `jobs` table, `retry_after=90`, `after_commit=true`, failed driver `database-uuids`, `failed_jobs` table, `job_batches` table. | Completed |
| Queue tables | Migrations exist for jobs/batches/failed_jobs (standard Laravel database queue). | Completed; production migration status **Requires manual dashboard action** |
| Health signal | Live `/api/health` reported `queue.driver=database`, `status=configured`. This is config/connectivity signal, not proof jobs are being processed. | Verified on production (config signal only) |
| Production execution evidence | No production `schedule:run` output, no queue worker run evidence, no `jobs`/`failed_jobs` inspection, no harmless queued job test captured. | **Blocked / Requires manual dashboard action** |

## 2. Required Hostinger cron entries (verify, do not duplicate)

Production backend path: `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend`

### Cron A — Laravel scheduler

```cron
* * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan schedule:run
```

### Cron B — Database queue worker (shared-hosting safe)

```cron
* * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50
```

**Rules:**
- Confirm PHP binary path on Hostinger (`/usr/bin/php` may vary; verify with `which php` or Hostinger docs). **Requires manual dashboard action**.
- Do **not** create duplicates. Duplicate `queue:work` can cause contention/duplicate processing patterns; duplicate `schedule:run` can cause overlapping scheduled work.
- Do **not** add unrelated cron jobs (no `eventshub.site`).
- `--stop-when-empty --max-time=50` is suitable for minute cron on shared hosting; avoid long-running daemon without supervisor.

## 3. hPanel verification checklist

1. hPanel > Cron Jobs: confirm exactly the two required entries exist, active, correct minute schedule, correct PHP path, correct artisan path. **Requires manual dashboard action**.
2. Check "View Output"/cron logs if available. Capture sanitized output. **Requires manual dashboard action**.
3. Confirm no duplicate TaisarTownHub scheduler/queue cron entries. **Requires manual dashboard action**.
4. Confirm no cron entry points to wrong domain/path.

## 4. Server-side verification commands (run on Hostinger after authorization)

```bash
cd /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend

# Scheduler
php artisan schedule:list
php artisan schedule:test
php artisan schedule:run -v

# Queue state (read-only inspection first)
php artisan queue:failed
php artisan queue:monitor database:default --max=100
```

DB inspections (read-only; use production DB credentials already configured, do not print):

```sql
SELECT COUNT(*) AS jobs_count FROM jobs;
SELECT COUNT(*) AS failed_count FROM failed_jobs;
SELECT id, queue, failed_at, exception FROM failed_jobs ORDER BY failed_at DESC LIMIT 20;
SELECT * FROM job_batches ORDER BY created_at DESC LIMIT 20;
```

## 5. Harmless queue processing test

**Requires manual dashboard action.** Only run an approved harmless job that has no unwanted email/business/customer effect.

Suggested pattern:
1. `php artisan queue:restart`
2. Dispatch a harmless test job (e.g., a no-op/log-only job if one exists) or use a controlled internal command approved by owner. Do not send real customer emails.
3. Run one queue cycle:

```bash
php artisan queue:work database --stop-when-empty --tries=1 --timeout=30 --max-time=30 -v
```

4. Verify `jobs` row removed, expected effect observed, no new `failed_jobs` row.
5. Check `php artisan queue:failed` and `storage/logs/laravel*.log` (sanitized).

## 6. Failed-job handling

| Action | Command | Caution |
|---|---|---|
| List failed jobs | `php artisan queue:failed` | Read-only |
| Retry one | `php artisan queue:retry <id>` | Only with authorization; may resend effects |
| Retry all | `php artisan queue:retry all` | **Requires manual dashboard action**; risky |
| Forget one | `php artisan queue:forget <id>` | Removes record only |
| Flush all | `php artisan queue:flush` | **Destructive to failed-job records**; backup/authorization required |
| Prune failed | `php artisan queue:prune-failed --hours=168` | Scheduled weekly; safe retention control |

## 7. Queued email delivery verification

SMTP must be fixed first. After SMTP is active and queue cron runs:
- Trigger a queued verification/reset/notification to an authorized test mailbox. **Requires credentials**.
- Confirm job processed, no `failed_jobs`, email delivered, timestamp captured.

## 8. Evidence to capture

- hPanel cron screenshot/text with exact commands (redact secrets if any). 
- `schedule:list` output.
- `schedule:run -v` sanitized output.
- `queue:work --stop-when-empty -v` sanitized output.
- `jobs`/`failed_jobs` counts before/after harmless test.
- `queue:failed` output.
- Sanitized `laravel.log` lines for failures.

## 9. Current blockers

**Updated 2026-12-04 with real Hostinger production evidence.**

| Blocker | Status |
|---|---|
| Hostinger hPanel/SSH evidence in this session | **Resolved** — hPanel Cron Jobs inspected; SSH evidence captured |
| `schedule:run` evidence | **Resolved** — exactly one `* * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan schedule:run` cron added; `php artisan schedule:list` shows **6** tasks; `app:production-check` reports 6 registered; no duplicate per-command entries remain |
| `queue:work` evidence | **Resolved** — exactly one `* * * * * /usr/bin/php /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/artisan queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50` cron; PHP 8.3.37 `/opt/alt/php83/usr/bin/php` used |
| Harmless queued job execution evidence | **Resolved** — a harmless queued mail test drained `jobs` 1→0 in ~60s with `failed_jobs=0` and the inbox received it |
| SMTP not active; queued email delivery not verifiable end-to-end | **Resolved** — `MAIL_MAILER=smtp`, Hostinger `smtp.hostinger.com:465`/`smtps`, `noreply@taisartownhub.com`; real inbox delivery verified, `failed_jobs=0` |
