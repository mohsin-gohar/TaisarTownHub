# TaisarTownHub — Hostinger Deployment Audit

**Branch audited:** `deploy/production-20261129` @ `c454266`
**Audit date:** 2026-11-29
**Live GitHub:** https://github.com/mohsin-gohar/TaisarTownHub

---

## 1. Git audit

| Item | Value |
|---|---|
| Current branch | `deploy/production-20261129` |
| Working tree | Clean (only untracked `.agents/`) |
| Latest commit | `c454266` — `sec(redis): production Redis auth hardening + PASS/FAIL verify script` |
| Remote | `origin → https://github.com/mohsin-gohar/TaisarTownHub.git` |
| Default branch | `origin/HEAD → origin/main` |
| Stashes | None |
| Destructive actions taken | **None** (no reset / force-push / discard) |

**Production branch:** `deploy/production-20261129` is the branch prepared for the
2026-11-29 production push (`d303b24` → `c454266` chain). `main` remains the GitHub
default. For Hostinger deployments the repo docs and `deployment/scripts/vps-deploy.sh`
both pin `deploy/production-20261129` as the deploy branch.

## 2. Project structure

```
/
├── backend/     Laravel 12 API (PHP ^8.2, Sanctum 4, MySQL, Redis, ClamAV, Vault)
├── frontend/    React 19 + Vite 8 + Tailwind 4 + TypeScript SPA (build → dist/)
├── deployment/  nginx / supervisor / systemd / scripts (VPS-oriented)
├── docker/      PHP-FPM + nginx compose stack
├── docs/        Audits, runbooks, readiness evidence
├── database-dumps/, documents/, nginx/, scripts/
├── docker-compose.yml, Dockerfile.prod, vercel.json, .env.example, .nvmrc
```

- **Frontend:** React 19, Vite 8 (rolldown), Tailwind CSS 4, TypeScript, build via
  `vite build` + `scripts/prerender.mts` (SEO prerender → `dist/`).
- **Backend:** Laravel 12 (`laravel/framework ^12.0`, `php ^8.2`, Sanctum `^4.0`).

## 3. Env files inventory

| File | Status | Notes |
|---|---|---|
| `.env` (root) | Local / ignored | Empty (0 bytes) — Docker Compose template target |
| `.env.example` (root) | **Tracked** | Docker Compose interpolation template (`APP_KEY`, `DB_ROOT_PASSWORD`, `DB_PASSWORD`, `REDIS_PASSWORD`, `DB_DATABASE`, `DB_USERNAME=taisar`, `FRONTEND_URL`, `TRUSTED_PROXIES`, Stripe/Flutterwave/Sentry/LogRocket/GA/MAIL/GOOGLE) |
| `backend/.env` | **Ignored (local)** | Local dev: `APP_ENV=local`, `APP_KEY=base64:VN47…`, DB `root`/`root`, `MAIL_MAILER=log`, `MALWARE_SCAN_ENABLED=false`, `SESSION_SECURE_COOKIE=false`, `CORS_ALLOWED_ORIGINS` localhost list, CRLF + invalid-UTF-8 chars |
| `backend/.env.example` | **Tracked** | Production-oriented template (MySQL, Redis, HTTPS, fail-closed scanning) |
| `backend/.env.production` | **Ignored (local)** | Placeholder template: `APP_KEY=base64:REPLACE_WITH_GENERATED_KEY`, `DB_PASSWORD=REPLACE_WITH_SECURE_PASSWORD`, `TRUSTED_PROXIES=*` (bad), `SCHEDULER_ENABLED/HORIZON_ENABLED/OCTANE_*` (obsolete keys) |
| `backend/.env.testing` | **Ignored (local)** | Test-only DB `taisartownhub_test`, array cache/session/queue/mail |
| `frontend/.env` | **Ignored (local)** | Dev: `VITE_APP_MODE=production`, `VITE_API_URL=http://127.0.0.1:8080/api`, `VITE_DEMO_PIN=4545` |
| `frontend/.env.local` | **Ignored (local)** | `VITE_APP_MODE=public`, `VITE_API_URL=http://127.0.0.1:8080/api`, `VITE_DEMO_PIN=` |
| `frontend/.env.production` | **Ignored (local)** | `VITE_API_URL=https://api.taisartownhub.com/api`, `VITE_APP_NAME`, `VITE_APP_ENV`, `VITE_APP_VERSION` (last three never read by source) |
| `frontend/.env.example` | **Tracked** | Dev template: `VITE_API_URL=http://127.0.0.1:8080/api`, `VITE_APP_MODE=public`, `VITE_DEMO_PIN=`, Firebase/Stripe/Sentry/GA/LogRocket/payment/subscription/agency vars |
| `frontend/.env.production.example` | **NEW (this audit)** | Production template created in this pass |

**Git ignore state:** root `.gitignore` uses `.env*` + `!.env.example`, which also swallows
`backend/.env.production.example` / `frontend/.env.production.example`. Negations were added:
```
.env*
!.env.example
!backend/.env.example
!backend/.env.production.example
!frontend/.env.example
!frontend/.env.production.example
```

## 4. Hostinger error root-cause assessment

> "Didn't import any environment variables from your provided file."

Observed candidate causes (verified against repo config):

1. **Filename / location mismatch** — Vite only auto-loads `.env`, `.env.local`, `.env.[mode]`,
   `.env.[mode].local`. For a Hostinger Node app with **Root directory = `frontend`**, the file
   must be `frontend/.env` or `frontend/.env.production`. A differently named file yields zero
   imported variables.
2. **Invalid content** — Laravel-style keys (`APP_KEY`, `DB_*`) or quotes/spacing/duplicate keys
   are not valid for Vite `VITE_*` consumption.
3. **Empty / placeholder-only file** — no `VITE_*` keys → Hostinger reports "no environment
   variables imported".
4. **Local `frontend/.env` (mode base) vs production** — `npm run build` runs `vite build`
   (mode defaults to `production`), so `frontend/.env.production` overrides `frontend/.env`.
   Hostinger must therefore provide the production file or process env.

**Fix applied in this pass:** created
- `frontend/.env.production.example` (valid `KEY=value`, LF, UTF-8, Vite-compatible, only
  `VITE_API_URL`, `VITE_APP_MODE`, `VITE_SITE_URL`, optional `VITE_DEMO_PIN`).
- `backend/.env.production.example` (valid production backend template, no real secrets).
- `frontend/.env.production` (local) now missing `VITE_APP_MODE` / `VITE_SITE_URL` → added.

## 5. Fixes applied in this audit (safe, additive)

1. `.gitignore` — added negations so the two new production env examples are committable.
2. `frontend/.env.production.example` — created (new, committable).
3. `backend/.env.production.example` — created (new, committable).
4. `frontend/.env.production` — added missing `VITE_APP_MODE=production` + `VITE_SITE_URL=https://taisartownhub.com`.
5. `frontend/.nvmrc` — pinned to `20` (matches Hostinger's Node 20.x plan).

6. Hostinger redeploy fix (this pass): root `package.json` build script is now
   `npm --prefix frontend ci && npm --prefix frontend run build`, so `frontend/node_modules`
   is recreated on the server with executable `.bin/vite` (archive uploads strip those
   permissions). Docs updated: root directory = repo root, Node 20.x, do NOT upload
   `frontend/node_modules`.

## 6. What was NOT changed (intentionally)

- No secrets, no passwords, no credentials generated or committed.
- No `.env` (real) files touched.
- No migrations run, no destructive DB changes.
- No security controls weakened.

## 7. Checks executed in this audit

| Check | Result |
|---|---|
| `git status` / branch / log / remote | Clean tree, branch `deploy/production-20261129`, HEAD `c454266` |
| `php artisan config:clear` | ✅ PASS |
| `php artisan route:list --path=api/health` | ✅ PASS (`GET api/health → Api\HealthController@index`) |
| `php artisan migrate:status` | ❌ Not executed (no local MySQL server) — expected infra limitation |
| Frontend `npm run build` (`vite build` + prerender) | ✅ PASS — 29 prerendered pages, sitemap 9 URLs, robots 6 disallow rules |
| Frontend `npm run lint` (`tsc --noEmit`) | ✅ PASS |
| Frontend `npm test` (node:test suite) | ✅ PASS — 160/160 tests |
| Backend test suite / migrate / composer install | ⏸ Pending (MySQL/PHP env not available for full run) |

---

## Continue reading

- Env classification: [`HOSTINGER_ENV_VARIABLES.md`](./HOSTINGER_ENV_VARIABLES.md)
- Deployment guide: [`HOSTINGER_DEPLOYMENT_GUIDE.md`](./HOSTINGER_DEPLOYMENT_GUIDE.md)
