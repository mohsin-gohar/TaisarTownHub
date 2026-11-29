# Phase 11.2 — Hosting Provider Compatibility

Status: **PARTIALLY VERIFIED** (local artifacts verified; provider accounts not accessible)

## Actual application requirements (from source, not assumed)

**Backend:** Laravel 12 (`composer.json`: `php:^8.2`, `laravel/framework:^12.0`), PHP 8.3 in `backend/Dockerfile.prod`, extensions `pdo_mysql, bcmath, intl, zip, gd, opcache, redis (phpredis)`; MySQL 8.4; Redis 7; ClamAV 1.4; nginx 1.27 TLS termination; queue worker (`queue:work --tries=3 --timeout=90`); scheduler (`schedule:work`); shared named volumes for `private_vault` and `public_storage`; `migrate` one-shot service; `APP_KEY` supplied at runtime only.

**Frontend:** Node (CI uses 20/22; local 26.6 works), Vite build, static SPA with `vercel.json` rewrites (`/api/*` → API host, `/(.*)` → `index.html`), security headers/CSP, `VITE_API_URL`, `VITE_SITE_URL`.

## Provider comparison (documented from existing repo docs + observed DNS)

| Option | Cost/card | PHP/Laravel | DB | Redis | Persistent private storage | Queue/scheduler | ClamAV | Custom domain/TLS | Suitable |
|--------|-----------|-------------|----|-------|----------------------------|-----------------|--------|-------------------|----------|
| Hostinger/InfinityFree shared (current apex DNS) | Free/low, may not need card | PHP 8.2+, .htaccess | MySQL 8 (limited) | No | Ephemeral/limited, no shared engine | No persistent workers; limited cron | No | Yes (Hostinger DNS observed) | **Demo/staging only** |
| Vercel (frontend, observed live) | Free tier, no card for basic | N/A (static build) | N/A | N/A | N/A | N/A | N/A | Yes (Vercel domain observed) | **Frontend production-capable** |
| Docker Compose stack in repo (`docker-compose.yml`) | Self-hosted VPS cost (owner-provisioned) | PHP 8.3-FPM via image | MySQL 8.4 | Redis 7 | Named volumes `private_vault`, `public_storage` | worker + scheduler services | ClamAV 1.4 | nginx TLS templates (certs owner-supplied) | **Production-capable architecture** |
| Render/managed container | Paid for always-on workers | Yes | Yes | Add-on | Persistent disk add-on | Yes | Custom install | Yes | **Paid/external dependency — no action taken** |

## Findings

| Severity | Finding | Status |
|----------|---------|--------|
| P1 | Shared hosting cannot run Redis, ClamAV, queue workers, scheduler, or shared persistent private vault. Using it for production would require disabling/altering security (malware scanning) — explicitly prohibited. | DOCUMENTED — not done |
| — | No-cost route observed: Vercel frontend (already live) + a self-hosted machine running the repo's Docker stack, with owner-supplied domain/TLS. Infrastructure cost is owner's existing hardware/VPS. | PREPARED, BLOCKED on owner |
| — | Existing docs (`PHASE_6_HOSTINGER_COMPATIBILITY.md`) correctly classify shared hosting as demo/staging only. | VERIFIED |
| — | `docker-compose.yml` provides Redis/ClamAV/worker/scheduler/shared volumes — suitable for production when hosted on a capable machine. | VERIFIED (config) |
| P2 | Docker daemon unavailable locally → compose smoke test not run. | BLOCKED |

## Non-actions

No provider selected, purchased, provisioned, or contacted. No card requirement introduced. No security weakening to fit a free plan.
