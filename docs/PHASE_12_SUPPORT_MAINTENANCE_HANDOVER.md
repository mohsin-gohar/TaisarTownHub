# Phase 12 — Support & Maintenance Handover

## Support surfaces (as built)

- Public support tickets: `POST /api/support/tickets`, `GET /api/support/tickets`, message thread; agency link from membership context (not client input); `findVisible()` tenant/creator scoping.
- Admin support: `/api/admin/support-tickets`, assignable staff, assign — requires `admin.support_tickets`.
- Audit trail: `/api/admin/audit-logs` — platform requires `admin.view_audit_logs`; agency reporters see own agency only; no write route (append-only at app boundary).

## Admin responsibilities

- Review `failed_jobs`, `document_quarantines`, moderation queue, agency approvals, promotions.
- Reconcile finance manually (cash ledger): payments, refunds, schedules, commissions; duplicate receipt numbers rejected.
- Verify two-agency isolation periodically with real accounts (not mocked).
- Rotate secrets in secret manager; if `APP_KEY` changes, run `vault:encrypt` with a verified backup.

## Common operational issues

| Symptom | Check |
|---------|-------|
| SPA shows no data | `api.` DNS + `/api/health` + CORS origins |
| Uploads rejected after enabling scanner | ClamAV daemon health; fail-closed is intended |
| Login 422 in browser tests | missing seeded demo accounts (fixture), not app defect |
| 500 on duplicate payment | fixed on unmerged branch (receipt validation → 422) |
| Pending migrations | `php artisan migrate:status`; release window only |

## Escalation

Owner approval required for: DNS/TLS/hosting changes, production DB/migrations, secret changes, merges of unmerged phase branches, deployment, paid services. Independent reviewer does not approve or merge.

## Handover limitations

The reviewed baseline (`1a899db`) has 13 backend test failures, RED CI, and 5 unmerged P1 security fixes. Support staff must be told the current release state is **not accepted**.
