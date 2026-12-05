# TaisarTownHub — Hostinger Deployment Guide

**Branch:** `deploy/production-20261129` @ `c454266`
**Frontend:** https://taisartownhub.com
**Backend API:** https://api.taisartownhub.com

---

## 1. Hostinger — Frontend (React / Vite) deployment settings

Use these settings on the Hostinger **Node.js** deployment screen:

| Setting | Value | Source / verification |
|---|---|---|
| Root directory | repo root (empty / `/`) | Root `package.json` holds the deploy build script; install/build run from here and call `npm --prefix frontend ci` |
| Node.js version | **20.x** (Hostinger plan) | Keep at 20 — Node 20 satisfies `package.json` engines `>=20`; root `.nvmrc` and `frontend/.nvmrc` both pin `20` |
| Install command | `npm ci` at the repo root (no frontend deps installed here) | Root `package.json` has no frontend deps; the root `build` script now runs `npm --prefix frontend ci` itself |
| Build command | `npm run build` at the repo root | Root `package.json`: `npm --prefix frontend ci && npm --prefix frontend run build` — `npm ci` recreates `frontend/node_modules` with correct executable `.bin/vite` permissions |
| Output directory | `dist` | Vite default; prerender writes into `dist/` |
| Framework preset | Vite | Vite 8 detected |

### Frontend environment variables to import / provide

Create or import this file content (Hostinger env import / `.env.production`):

```env
VITE_API_URL=https://api.taisartownhub.com/api
VITE_APP_MODE=production
VITE_SITE_URL=https://taisartownhub.com
VITE_DEMO_PIN=
```

**Fallback added in this pass (no env file needed):** production builds now bake in
`https://api.taisartownhub.com/api` (api.ts), `APP_MODE=production`
(appMode.ts) and the demo-seed alias (vite.config.ts mode detection). Verified by
building with all `.env` files temporarily removed: build succeeded, prerender wrote
29 pages, API/site URLs are present in the bundle, no localhost API URL, and
`erpSeed.empty` chunk is used instead of demo credentials. So if Hostinger's
"Import .env" fails, simply **delete all env fields and deploy** — the build is
still correct.

Or via Hostinger environment variable UI (build-time inlining requires Vite prefix):

```
VITE_API_URL = https://api.taisartownhub.com/api
VITE_APP_MODE = production
VITE_SITE_URL = https://taisartownhub.com
VITE_DEMO_PIN =
```

### Why Hostinger said "Didn't import any environment variables from your provided file"

- Vite auto-loads `.env`, `.env.local`, `.env.<mode>`, `.env.<mode>.local` where `<mode>` =
  build mode (`production` for `vite build`).
- With Hostinger root directory = repo root (build runs at root, then Vite runs inside `frontend`), the accepted env file names are `frontend/.env` or `frontend/.env.production`.
  - `frontend/.env` (loaded in all modes), or
  - `frontend/.env.production` (loaded for production builds).
- The file must contain valid `KEY=value` lines with `VITE_`-prefixed keys and no invalid
  characters/quotes/duplicates.
- The committed template is now `frontend/.env.production.example` (copy → `.env.production`).

**Do not** put backend secrets (`APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD`, `MAIL_*`,
`STRIPE_*`, `FLUTTERWAVE_*`) into frontend env files — they are public by design (Vite
inlines `VITE_*` into the client bundle).

## 2. Hostinger — Backend (Laravel) deployment requirements

Backend is **not** served by the Hostinger Node deployment. It runs as PHP (Laravel) — on
Hostinger this means the **PHP** deployment mode (document root `backend/public`, with
`public/index.php` as entry) or a VPS/PHP container (see `deployment/`, `docker/`).

Minimum requirements:

| Requirement | Value / detail |
|---|---|
| PHP version | **8.2+** (composer `php ^8.2`; Docker uses PHP 8.3; Hostinger shared typically 8.1/8.2+ — select 8.2/8.3) |
| Extensions | `pdo_mysql`, `bcmath`, `intl`, `zip`, `gd`, `opcache`, `redis` (phpredis), plus standard: `openssl`, `pdo`, `tokenizer`, `xml`, `ctype`, `json`, `mbstring`, `curl`, `dom`, `fileinfo` |
| Database | MySQL 8 (`DB_CONNECTION=mysql`, `DB_PORT=3306`) |
| Redis | Required for production cache/session/queue in Docker/VPS stack; shared hosting → use `CACHE_STORE=database`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=sync` (see compatibility findings) |
| Queue | `QUEUE_CONNECTION=redis` + supervised worker (`queue:work`) on capable host; `sync` fallback elsewhere |
| Scheduler | `schedule:work` / cron `* * * * * php artisan schedule:run` |
| Malware scan | ClamAV daemon + `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true` (VPS only; shared hosting cannot run ClamAV safely) |
| Storage | Private vault on local disk outside web root; `storage:link` only for public disk; permissions 755/775 |

### Backend env template (copy → `backend/.env`)

```env
APP_NAME="TaisarTownHub API"
APP_ENV=production
APP_KEY=<generated: php artisan key:generate --force>
APP_DEBUG=false
APP_URL=https://api.taisartownhub.com
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=<hostinger-mysql-host>
DB_PORT=3306
DB_DATABASE=taisartownhub
DB_USERNAME=<dedicated-app-user>
DB_PASSWORD=<user-secret>
SANCTUM_STATEFUL_DOMAINS=taisartownhub.com,www.taisartownhub.com
SANCTUM_TOKEN_PREFIX=tth_
CORS_ALLOWED_ORIGINS=https://taisartownhub.com,https://www.taisartownhub.com
FRONTEND_URL=https://taisartownhub.com
BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=<redis-secret>
REDIS_PORT=6379
SESSION_SECURE_COOKIE=true
SESSION_LIFETIME=120
SESSION_DRIVER=redis
MAIL_MAILER=smtp
MAIL_SCHEME=tls
MAIL_HOST=<smtp-host>
MAIL_PORT=587
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<smtp-pass>
MAIL_FROM_ADDRESS=noreply@taisartownhub.com
MALWARE_SCAN_ENABLED=true
MALWARE_SCAN_FAIL_CLOSED=true
CLAMAV_SOCKET=127.0.0.1:3310
FILE_VAULT_ENCRYPTION=true
VAULT_QUARANTINE_RETENTION_DAYS=30
TRUSTED_PROXIES=<real-proxy-cidrs>
```

### Backend commands (VPS / capable host)

```bash
composer install --no-dev --optimize-autoloader
php artisan config:clear
php artisan route:list
php artisan migrate --force        # only with approved backup
php artisan config:cache
php artisan route:cache
php artisan storage:link
php artisan vault:encrypt          # after APP_KEY rotation
```

## 3. DNS & SSL checklist

### Frontend
- Domain: `https://taisartownhub.com`
- DNS: A/AAAA record for `taisartownhub.com` → hosting IP (Hostinger), nameservers pointed at Hostinger.
- SSL: Let's Encrypt via Hostinger auto-SSL / Certbot (apex + www).

### Backend
- Domain: `https://api.taisartownhub.com`
- DNS: `api` A record → same or separate hosting IP.
- SSL: Let's Encrypt for `api.taisartownhub.com`.

### Laravel-side origin requirements (backend config)
- `CORS_ALLOWED_ORIGINS` must include exactly the frontend origins:
  `https://taisartownhub.com,https://www.taisartownhub.com` (no wildcard, no localhost in prod).
- `SANCTUM_STATEFUL_DOMAINS` must include the frontend host(s) serving the SPA.
- `FRONTEND_URL` = `https://taisartownhub.com` (mail links: reset/verify/OAuth).
- `SESSION_SECURE_COOKIE=true` + HTTPS.
- `TRUSTED_PROXIES` = real proxy CIDRs (nginx/LB); not `*` in hardened setups.

**Obsolete origin:** `https://taisartownhub.vercel.app` appears in older env templates —
keep only while the Vercel frontend is actually live; remove once confirmed the custom domain
serves the frontend.

## 4. Post-deployment smoke tests

```bash
# Frontend
curl -fsS https://taisartownhub.com/ | head
curl -fsS https://taisartownhub.com/sitemap.xml
curl -fsS https://taisartownhub.com/robots.txt

# Backend
curl -fsS https://api.taisartownhub.com/api/health
curl -fsS https://api.taisartownhub.com/up

# Auth / API surface
curl -fsS -X POST https://api.taisartownhub.com/api/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"...","password":"..."}'
```

Full plan: `docs/PHASE_11_PRODUCTION_SMOKE_TEST_PLAN.md`, `docs/PHASE_12_PRODUCTION_SMOKE_TEST_PLAN.md`.

## 5. Production blockers (current)

1. **Hosting capability mismatch:** shared Hostinger hosting cannot provide Redis, ClamAV,
   persistent queue workers, scheduler daemons, or shared persistent private storage for a
   production Laravel backend → VPS-grade host required for full production backend.
2. **Live secrets not yet provisioned:** `APP_KEY`, DB credentials, Redis password, SMTP.
3. **DNS / SSL not yet cut over** for `api.taisartownhub.com`.
4. **DB migrations** pending on live DB (run only after backup + approval).
5. **Google OAuth / payment gateways / monitoring** intentionally left disabled (cash-only).

## 6. Safe next actions

1. Commit the new example files + `.gitignore` fix on `deploy/production-20261129`.
2. Push branch (normal push, no force) — user action.
3. On Hostinger: set Node 20.x, root dir = repo root, `npm ci`, `npm run build`, output `dist`. Do NOT upload `frontend/node_modules` — the root build script reinstalls it with `npm ci` so the `vite` binary is executable.
4. Import frontend env (`.env.production` content above) — fixes the "Didn't import" error.
5. Provision backend on capable host with the backend env template.
6. Run smoke tests, then go-live checklist.

## CURRENT CANONICAL ARCHITECTURE (overrides historical steps above)

- **Hostinger shared profile:** `backend/.env.hostinger-shared.example`; PHP 8.3; MariaDB; no assumed Redis, Docker, persistent workers, Supervisor, or ClamAV daemon. `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`; scheduler `* * * * * php artisan schedule:run`; `queue:work ... --stop-when-empty` only if the plan permits CLI cron; otherwise use safe synchronous queueing after verification. No automatic Composer migration; `php artisan migrate --force` only after backup + explicit authorization + isolated dry-run. `APP_KEY` out-of-band; never read/print/regenerate here. Payments `PAYMENTS_ENABLED=false`. R2/ClamAV not assumed.
- **Optional VPS profile:** `deployment/hostinger-vps/.env.example` + `deployment/hostinger-vps/`; Redis/persistent workers/ClamAV only after verifying availability. Not the shared-Hostinger claim.
- **Frontend:** `https://taisartownhub.com`; **API:** `https://taisartownhub.com/api`; fallback `/api`. `APP_URL=https://taisartownhub.com`, `FRONTEND_URL=https://taisartownhub.com`. Separate optional Vercel/VPS configs not canonical Hostinger production.
- **Google OAuth callback:** `https://taisartownhub.com/api/auth/google/callback`; register exactly in Google Cloud Console. No `https://api.taisartownhub.com/api/auth/google/callback` in canonical shared profile. **No OAuth provider credentials created.**
- **Current repository:** `repair/complete-audit-20261201`. Historical `deploy/production-*` commits/branches above not merged. No production deploy performed in this session.
- Details: `AUDIT/HOSTINGER_DEPLOYMENT_GUIDE.md`, `AUDIT/HOSTINGER_DEPLOYMENT_READINESS.md`, `AUDIT/HOSTINGER_ROLLBACK_GUIDE.md`, `AUDIT/FINAL_RELEASE_SIGNOFF.md`.
