# Phase 12 — Incident Response Runbook

## Triage entry points

- `GET /api/health` — DB + integration status; 503 = degraded.
- `php artisan app:production-check --strict` — config readiness.
- `failed_jobs` table — queue failures.
- `storage/logs/laravel-*.log` — application errors (14-day retention in template).
- nginx access/error logs — gateway.
- `document_quarantines` — rejected uploads.

## Scenarios

| Incident | Immediate action | Recovery |
|----------|------------------|----------|
| App outage | Check health, nginx `:80 /healthz`, container status | Restart service; if release-related, roll back to previous pinned image |
| DB outage | Health shows `database: unavailable` (503) | Restore DB from matching backup; keep app offline until integrity checks pass |
| Redis outage | Compose cache/session/queue fail | Restore Redis service from persistence; app has no silent fallback in compose |
| Queue backlog | Inspect `jobs`/`failed_jobs`; check worker `restart: unless-stopped` | Restart worker; investigate failing job class; never delete failed rows without review |
| Scheduler stopped | Confirm `schedule:work` service; 4 tasks registered | Restart scheduler; check `withoutOverlapping` locks |
| ClamAV unavailable | Uploads should be **blocked** (fail-closed) | Restore daemon; do NOT disable scanning to accept uploads |
| Private vault failure | Health/410 on downloads; check disk mount + `APP_KEY` | Restore matching vault archive; verify checksum; `vault:encrypt` only after key restore |
| Suspected tenant exposure | Preserve logs; revoke affected tokens; audit `audit_logs` | Keep app offline if evidence of cross-tenant read; restore from known-good point; commission review |
| Security incident | Isolate host, preserve logs/backups, rotate secrets via secret manager | Follow owner's incident policy; no secret change in this runbook without approval |
| Failed release | Stop writers/queue/scheduler; keep last known-good backup | Restore DB + vault from same timestamp; re-run migration status + production check |

## Escalation

Owner decides go/no-go, provider escalation, and any public disclosure. No deployment/rollback action is authorized by this document alone.
