# Phase 11 — Test Evidence (local only)

Branch: `audit/kilocode-phase-11-production-readiness`
Date: 2026-11-29

## Commands and outputs

| Command | Output summary | Exit | Status |
|---------|----------------|------|--------|
| `Resolve-DnsName taisartownhub.com -Type A` | A `145.79.24.31`, `145.79.29.20`; NS `horizon/orbit.dns-parking.com` | 0 | VERIFIED |
| `Resolve-DnsName www.taisartownhub.com` | CNAME → `www...cdn.hstgr.net`; A `145.79.29.67`, `145.79.24.18` | 0 | VERIFIED |
| `Resolve-DnsName api.taisartownhub.com` | no records | 1 | BLOCKED |
| `Resolve-DnsName ... -Type MX` | `mx1/mx2.hostinger.com` | 0 | VERIFIED |
| `Resolve-DnsName ... -Type TXT` | `v=spf1 include:_spf.mail.hostinger.com ~all` | 0 | VERIFIED |
| `Invoke-WebRequest -Method Head` apex/www/vercel | HTTP 200 | 0 | VERIFIED |
| `Invoke-WebRequest ... api.../api/health` | DNS resolution failure | 1 | BLOCKED |
| `php -v`, `php -m` | PHP 8.2.12; required extensions present (no redis locally) | 0 | VERIFIED |
| `composer install` in worktree | completed | 1 (PowerShell stderr) | VERIFIED |
| `DB_DATABASE=taisartownhub_phase11 php artisan migrate --force` | 58/58 DONE | 0 | VERIFIED |
| `php artisan app:production-check` | 22 passed · 1 warning · 0 failures | 0 | VERIFIED |
| `npm ci && npm run build` | built in 2.17s | 0 | VERIFIED |
| `git ls-files` / `git check-ignore` | only `.env.example` tracked; `.env` variants ignored | 0 | VERIFIED |
| grep for hardcoded secret patterns | no hits | — | VERIFIED |
| `nginx -t` | not run — nginx absent | — | NOT TESTED |
| `docker compose config` | not run — docker absent | — | BLOCKED |

Logs: `C:/Users/mohsi/AppData/Local/Temp/opencode/phase11-migrate.txt`, `phase11-build.txt`.

## Real vs not verified

- **Real**: read-only DNS resolution, live HTTP HEAD to frontend domains, local MySQL migration run, local PHP/Node builds, config file inspection.
- **Not real**: no provider account access, no production DB, no TLS certificate, no Docker/nginx runtime, no restore drill, no smoke tests against production.

## Note on test counts

No backend/frontend test suite was re-run in this phase; Phase 11 acceptance relies on prior phase evidence plus the local migration/build/config checks above. CI status on `origin/main` is not claimed as live (workflow definitions inspected; no run triggered by this work).
