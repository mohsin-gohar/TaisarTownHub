# Phase 11 — Blockers & Exact Owner Approvals Required

Status: **DEPLOYMENT BLOCKED PENDING OWNER APPROVAL**

## Owner-gated items

| # | Item | Exact approval / action needed | Evidence |
|---|------|--------------------------------|----------|
| 1 | Domain/ DNS | Authorize registrar/Hostinger DNS change: create `api` A/AAAA/CNAME for `api.taisartownhub.com`; confirm apex/www canonical strategy | `api.` currently NXDOMAIN (read-only DNS) |
| 2 | Hosting backend | Choose/provision a PHP/Laravel-capable host with Redis, ClamAV, workers, scheduler, persistent storage; approve any cost | Shared hosting unsuitable (Phase 6 docs) |
| 3 | TLS | Supply/install certificates for apex/www/api into `nginx/ssl/`; confirm renewal automation | nginx config references cert files; none verified |
| 4 | Production DB | Provision MySQL 8.x + least-privilege user; approve migration execution window | 58 migrations locally verified; production NOT run |
| 5 | Secrets | Supply `APP_KEY`, DB/Redis passwords, mail, OAuth (if enabled) via environment/secret manager — never in repo | Only `.env.example` tracked |
| 6 | SMTP | Provide authorized SMTP account or explicitly keep mail non-production transport | `.env` `MAIL_MAILER=log` locally |
| 7 | Google OAuth | Provide approved Google client or keep disabled (explicit 503) | optional |
| 8 | Backup target | Approve encrypted off-site storage + credentials; no paid service without approval | scripts present, target absent |
| 9 | Monitoring | Approve external error/alert account or accept local-only health | no account |
| 10 | Capacity | Provide host specs and expected load | not measured |
| 11 | Phase 9/10 integration | Decide whether to merge/evaluate unmerged Phase 9 (`e96433f`) and Phase 10 (`1a899db`) before release | both unmerged |
| 12 | Production smoke tests | Explicit authorization before any test against production | plan prepared only |
| 13 | Deployment | Explicit go-live authorization and maintenance window | no deployment performed |

## Master checklist handling

Canonical `docs/MASTER_COMPLETION_TODO.md` is absent on `origin/main` and this branch. Phase 11 source verified from `origin/audit/phase-7-agency-erp-workflows` @ `7468c50`, where all Phase 11 items are owner-gated `[!]`. No replacement checklist created. All items above map to BLOCKED / OWNER APPROVAL REQUIRED — none marked VERIFIED on the basis of a runbook.

## Non-negotiable

Do not weaken tenant isolation, vault encryption, malware fail-closed scanning, or file persistence to fit unsupported hosting. Cash/manual ledger continues without payment credentials.
