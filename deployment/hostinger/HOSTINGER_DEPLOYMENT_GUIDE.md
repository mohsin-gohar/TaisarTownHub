# Hostinger Premium — Exact Deployment Guide (PHP/HTML + static React)

> **Update (VPS authoritative path):** For complete production SaaS, use Docker Compose on Hostinger VPS: `deployment/hostinger-vps/`. This guide is for Hostinger Premium shared-hosting **frontend staging only** where security controls remain intact. Premium shared hosting cannot be assumed to satisfy ClamAV fail-closed, Redis workers, scheduler, and private vault requirements.

**Prepared:** 2026-11-30 · **Branch:** `deploy/production-20261129` @ `b99b907`
**Packages:** `frontend-upload.zip`, `backend-app.zip`, `backend-public.zip` (this folder)

> Nothing in this guide has been executed on your Hostinger account. No DNS,
> domain assignment, Web App deletion or database change was performed.

## 0. Golden rules for this deployment

1. **Stage first.** Use the temporary/preview domain Hostinger provides for the site.
   Do **not** touch `taisartownhub.com` while it is attached to the Node.js Web App.
2. **Do not delete the existing Node.js Web App** and do not reassign the main domain.
3. All paths below with `<...>` are placeholders — get the real values from **hPanel →
   File Manager path bar** or **SFTP/FTP account details**. I will not invent them.
4. **Never upload a real `.env`** in any ZIP. Create it on the server with `chmod 600`.

## 1. What is in each ZIP

| ZIP | Extract to | Purpose |
|---|---|---|
| `frontend-upload.zip` | `public_html/` (or staging site `public_html/`) | Static React build — contents at archive root, includes `.htaccess` for SPA routes |
| `backend-app.zip` | private dir outside `public_html`, e.g. `<home>/taisartownhub-backend/` | Laravel app + production `vendor/` (no `.env`, no tests, no dev packages) |
| `backend-public.zip` | `<site>/public_html/api/` | **Only** Laravel's `public/` front controller + `.htaccess` for `api.` subdomain |

## 2. Exact staging layout (recommended)

```
<home>/
├── taisartownhub-backend/            <- backend-app.zip here (PRIVATE, outside public_html)
│   ├── app/  bootstrap/  config/  database/  resources/  routes/
│   ├── public/  storage/  vendor/  artisan  composer.json  composer.lock
│   └── .env                          <- create on server, chmod 600
│
└── domains/
    └── <staging-domain>/public_html/  <- frontend-upload.zip here
        ├── index.html  assets/  *.html  sitemap.xml  robots.txt  .htaccess
        └── api/                       <- backend-public.zip here
            ├── index.php  .htaccess  favicon.ico  robots.txt
            └── (index.php $appBase = '<home>/taisartownhub-backend')
```

## 3. Where to obtain the values you must fill in

| Placeholder | Where in hPanel |
|---|---|
| `<home>` | File Manager path bar / SFTP account details (e.g. `/home/uXXXXXX`) |
| `<staging-domain>` | Website → Advanced / Preview (temporary) domain — use the exact name shown in your account |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | hPanel → Databases → MySQL Databases / MySQL Users |
| API subdomain document root | hPanel → Domains → Subdomains (`api`) — default is `public_html/api`; if hPanel offers a custom doc-root field, point it at `<home>/taisartownhub-backend/public` and use the **original** `public/index.php` from `backend-app.zip` instead of the patched one |

## 4. Step-by-step staging deployment

1. **Back up the current staging/public_html** (File Manager → compress → download, or SFTP).
2. Extract `frontend-upload.zip` into `<staging-site>/public_html/`.
   - Verify `index.html`, `assets/`, `.htaccess`, `sitemap.xml` are at that level (**no `dist/` folder**).
3. Extract `backend-app.zip` into `<home>/taisartownhub-backend/` (outside any `public_html`).
4. Extract `backend-public.zip` into `<staging-site>/public_html/api/`.
5. Edit `<staging-site>/public_html/api/index.php`, replacing
   `/REPLACE_WITH_PRIVATE_BACKEND_APP_ABSOLUTE_PATH` with `<home>/taisartownhub-backend`.
6. In hPanel create subdomain `api.<staging-domain>` with document root `public_html/api`
   (or custom doc root if available — see table above).
7. Select PHP **8.2 or 8.3** for the site. Verify extensions with a `phpinfo()` file
   (delete it afterwards). Required: `pdo_mysql, mbstring, openssl, tokenizer, dom,
   xml, fileinfo, ctype, json, curl, bcmath, zip, gd`; `intl` and `opcache` recommended.
   Composer is **not needed on the server** — `vendor/` is already production-only.
8. Create MySQL database + dedicated user in hPanel; never use MySQL root.
9. Create `<home>/taisartownhub-backend/.env` from `backend.env.example`, chmod 600:
   - fill DB values from hPanel;
   - `APP_KEY=` → run `php artisan key:generate --force` **only if no live key exists**;
   - keep `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true` (see compatibility report);
   - keep `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.taisartownhub.com`,
     `FRONTEND_URL=https://taisartownhub.com`, CORS/Sanctum values as in the template.
10. Permissions: make `storage/` and `bootstrap/cache/` writable by the PHP user
    (typically 775 via File Manager, 755 elsewhere). Run `php artisan storage:link` if
    symlinks are permitted; if not, public media URLs will fail — record as a blocker.
11. **With explicit approval and a fresh DB backup:** `php artisan migrate --force`.
    Never run `migrate:fresh`, `db:wipe` or production seeders.
12. Cache: `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
13. Cron (hPanel → Cron Jobs): `* * * * * cd <home>/taisartownhub-backend && php artisan schedule:run >> /dev/null 2>&1`.
14. Queue (best-effort on shared): `*/1 * * * * cd <home>/taisartownhub-backend && php artisan queue:work database --stop-when-empty --tries=3 --timeout=60 >> /dev/null 2>&1`.
    This is NOT a persistent worker — see compatibility report.
15. Run `HOSTINGER_SMOKE_TESTS.md` against the **staging** domain.

## 5. Switching the production domain (LATER, manual)

Only after all staging smoke tests pass and the ClamAV blocker is resolved:

- In hPanel, point `taisartownhub.com` document root at the folder holding the static build
  (do not delete the Node Web App; reassign the domain only via hPanel yourself).
- Add subdomain `api.taisartownhub.com` → `public_html/api` (or custom doc root as above).
- Install SSL for both hostnames in hPanel (Let's Encrypt).
- Confirm `CORS_ALLOWED_ORIGINS` / `SANCTUM_STATEFUL_DOMAINS` / `FRONTEND_URL` remain the
  production values; no localhost entries.

## 6. Frontend SPA routing note

`frontend/.htaccess` serves real files first (including prerendered `properties.html`,
`agencies.html`, etc.), then falls back to `index.html`, and explicitly excludes `/api/*`
so the Laravel front controller handles API requests. Direct refresh of
`/properties`, `/gallery`, `/reset-password` therefore works on Apache.

## 7. Reproducible packages

Run `powershell -File deployment/hostinger/build-packages.ps1` locally any time.
It rebuilds `dist/`, creates the three ZIPs from scratch, and never writes real secrets.
