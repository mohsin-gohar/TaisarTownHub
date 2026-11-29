# Phase 12 — Architecture Handover (as-built)

Baseline: `origin/main` @ `1a899db`.

## System shape

- **Frontend**: React 19 + Vite SPA, 79 `.tsx` components, 17 SEO routes, static build (`npm run build` verified), deployed on Vercel (apex/www return 200). `vercel.json` rewrites `/api/*` → `https://api.taisartownhub.com/api/*` (host currently NXDOMAIN).
- **Backend**: Laravel 12 / PHP 8.3-FPM, 32 controllers, 47 models, 7 services, 5 middleware, 58 migrations, 203 API routes. Sanctum token auth; MFA; RBAC via 78 catalog entries + role grants.
- **Database**: MySQL 8.x, `utf8mb4_unicode_ci`, strict mode, FKs/indexes, soft deletes on selected models. 58/58 migrations verified on disposable MySQL.
- **Tenant isolation**: agency context from active memberships (`AgencyContext` middleware → `agency_id` request attribute); controllers scope via `forAgency`/`findScoped`/`findVisible`. Note: P1 gaps on base are fixed only on unmerged branches (see security report).
- **Storage**: private disks `documents`/`quarantine` outside web root, AES-256-GCM via `APP_KEY`-derived key, `SecureFileStore` gateway, named volumes in compose for cross-replica sharing.
- **Background**: `$user->notifications()` queued (`ShouldQueue`) with retry/backoff; `queue:work --tries=3 --timeout=90`; 4 scheduled tasks in `routes/console.php` with `withoutOverlapping()` on 2; `failed_jobs` table + weekly prune.
- **Integrations**: ClamAV INSTREAM scanner (fail-closed when configured), SMTP mail (log transport locally), Google OAuth (explicit 503 when unconfigured), manual/cash ledger (no payment gateway).
- **Monitoring**: `/api/health` with DB + explicit integration statuses; `app:production-check` preflight (22 passed, 1 warning locally).
- **Infrastructure**: `docker-compose.yml` with mysql/redis/clamav/migrate/backend/frontend/nginx/worker/scheduler and shared volumes; nginx TLS termination, HSTS, CSP.

## Communication flow

Browser → Vercel static SPA → (rewrite) API host → nginx → PHP-FPM Laravel → MySQL/Redis → private vault / ClamAV. Auth token in `Authorization: Bearer`; CORS exact origins; trusted proxies from env.

## Gaps affecting the handover

- API hostname unresolved → the described flow is broken until DNS is provisioned.
- Four P1 code fixes and three test-harness fixes exist only on unmerged branches.
- No production infrastructure exists; all deployment artifacts are prepared only.
