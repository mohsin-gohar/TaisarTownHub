# ROOT-DOMAIN RELEASE RUNBOOK — taisartownhub.com

## Goal
Final website root must be `https://taisartownhub.com/`, **not** `/staging/`.

## Packages (keep separate)
| Package | Base path | Output | Purpose |
|---|---|---|---|
| `deployment/hostinger/staging-upload.zip` | `/staging/` | `staging/` | Temporary staging test; preserved, not reused for root |
| `deployment/hostinger/root-domain-upload.zip` | `/` | `public_html/` root | Final root-domain frontend |

Tracked production ZIPs (`frontend-upload.zip`, `backend-app.zip`, `backend-public.zip`) are never overwritten by the root builder.

## Build (already performed by agent)
```powershell
.\deployment\hostinger\build-root.ps1
```
The builder sets, in its own process only:
- `VITE_BASE_PATH=/`
- `VITE_API_URL=/api` (same-origin API contract; no unverified external hostname)
- `VITE_APP_MODE=production`
- `VITE_PUBLIC_DEMO_DATA=false`
- `VITE_SITE_URL=https://taisartownhub.com`

It runs `npm ci`, `tsc --noEmit`, 165 frontend tests, Vite build + prerender, and `check:bundle`. It asserts:
- `index.html` references `/assets/...`
- no `/staging/...` reference exists anywhere in the root build
- `.htaccess` uses `RewriteBase /` and falls back to `/index.html`
- archive root contains `index.html`, `assets/`, `.htaccess`, `sitemap.xml`, `robots.txt`
- no nested `dist/`, no `node_modules`, no `.env`

## Hostinger pre-release state (prepared, not deployed)
- Live root: `domains/taisartownhub.com/public_html/`
- Current live root still contains `default.php` and `staging/`; agent does **not** replace them.
- Full backup of current root is created before any release preparation:
  `/home/u601308294/domains/taisartownhub.com/private_taisar_source/public_html_backup_<timestamp>/`
- Root-domain ZIP is staged in the **private** source directory, never in `public_html`:
  `/home/u601308294/domains/taisartownhub.com/private_taisar_source/root-domain-upload.zip`

## Exact father action (DO NOT let the agent perform it)
1. In Hostinger File Manager, open `domains/taisartownhub.com/public_html/`.
2. Confirm the backup directory exists under `private_taisar_source/`.
3. Extract `root-domain-upload.zip` **directly into `public_html/` root** (not into `public_html/root-build/`, not into `staging/`).
4. Allow overwrite of `index.html`, `assets/`, prerendered `*.html`, `sitemap.xml`, `robots.txt` and `.htaccess`.
5. Keep `default.php` and `staging/` unless you explicitly decide otherwise.
6. Verify from a fresh browser tab:
   - `https://taisartownhub.com/` → homepage with correct title, no `/staging/` URL
   - `https://taisartownhub.com/assets/<hashed>.js` → 200
   - `https://taisartownhub.com/assets/<hashed>.css` → 200
   - `https://taisartownhub.com/properties` → correct page after direct refresh
   - `https://taisartownhub.com/agencies` → correct page after direct refresh
7. If any check fails, restore from the timestamped backup.

## API / backend status (honest)
- Frontend is built with same-origin `/api`; it does **not** bake in an unverified external API hostname, fake data, or demo credentials.
- Laravel backend is **not deployed** on this Premium shared hosting account; MySQL, Redis, ClamAV, persistent workers and scheduler are not configured here.
- Until a real backend is deployed and `/api/health` proves database connectivity, API-backed modules (properties, agencies, maps, auth, uploads) are **BLOCKED / NOT VERIFIED**.
- Do **not** set `MALWARE_SCAN_ENABLED=false` or `MALWARE_SCAN_FAIL_CLOSED=false` to make uploads appear functional.
- Full-stack production target remains the authoritative VPS path in `deployment/hostinger-vps/`.

## Live follow-up verification — 2026-12-04

This dated section supersedes the older 2026-11-30 backend-not-deployed status above
for the current live host. Historical deployment notes are retained as history.

### Live root and API
- `https://taisartownhub.com/` and `/login` respond successfully; the root is
  currently served by Hostinger (HCDN/hPanel), not by the new Vercel preview.
- `GET https://taisartownhub.com/api/health` returned `200`, `status=healthy`,
  and `database=Mysql connected`.
- The health response reported SMTP enabled, database queue/cache configured,
  malware scanning enabled with ClamAV and fail-closed=true, and vault encryption
  enabled. These are health/configuration signals; they do not independently prove
  successful SMTP delivery or a real clean/infected ClamAV verdict.
- Public API checks returned zero agencies (`total=0`), an empty sale-property
  array, and an empty videos array. No real public inventory was present at the time
  of verification; do not fill this with invented agency/property records.
- `https://api.taisartownhub.com` was unreachable, while the root-domain
  `/api/*` endpoints were reachable. Hostinger's frontend build configuration
  therefore uses same-origin `VITE_API_URL=/api`. A separate API hostname should
  only be used after DNS, TLS, CORS and route mapping are verified.

### Vercel and Clerk
- Repair branch `repair/complete-audit-20261201` commit
  `4878577a8e41095f531822915b8c1560d50c67c4` has a READY **preview** deployment;
  this is not the production deployment or a DNS cutover.
- Vercel's current production deployment is still from `main` at
  `92a3f92b6827a693232b4709f6c72ae898ed4e5c`. The apex domain's DNS is managed
  externally by Hostinger and its current records are not aligned to Vercel.
- Clerk integration remains additive to Sanctum and default-off:
  `CLERK_AUTH_ENABLED=false`, `CLERK_ALLOW_PRODUCTION=false`. Production Clerk
  keys/webhook configuration and a live end-to-end login, MFA, RBAC and tenant
  acceptance test have not been verified. Do not claim production Clerk login is live.

### Current release decision
- Existing Hostinger root + Laravel API health: **LIVE / HEALTHY**
- Public agencies/properties/videos: **EMPTY / OWNER CONTENT REQUIRED**
- Repair branch: **PREVIEW READY / PR #42 STILL OPEN**
- Production Clerk auth: **NOT ENABLED / NOT VERIFIED**
- Vercel production cutover: **NOT PERFORMED**
- No DNS change, merge, migration, production deployment or Clerk enablement was made
  during this verification.

## Production verdict
- Root frontend package: **READY**
- Root deployment performed by agent: **NO**
- Backend/database connected: **NO**
- Full SaaS production approval: **NO-GO** until backend + database are actually deployed and verified.

## Actual deployment evidence — 2026-11-30

### Frontend — PASS
- Root frontend was actually extracted into `public_html/` from `root-domain-upload.zip`.
- Deployed commit: `c58ea51c226d20c1caeedd6489b44fc8e6a6c397`
- Deployed ZIP SHA256: `074fa3512253f690264121370772a21d4123a69906d66be4a9782df71264d1b5`
- Verified live URLs: `/`, `/properties`, `/agencies`, `/maps` — all 200 (301→200 for prerendered routes), correct titles.
- Assets verified 200; missing assets and `/api/*` return genuine 404s, not SPA fallback.
- `default.php` and `staging/` preserved.
- Backup: `/home/u601308294/domains/taisartownhub.com/private_taisar_source/pre_deploy_backup_final/` (44,127 files, includes hidden files).

### Backend package verification — PASS
- `backend-app.zip` SHA256: `EEE4C3E573850239A57D6400FB52CDF1F113A90B76DA2C622333A13C4B5DDE43` (7,568 entries; `artisan`, `vendor/`, `app/`, `bootstrap/`, `config/`, `routes/`, `database/migrations/`, `composer.json`, `composer.lock` present).
- `backend-public.zip` SHA256: `46DBC6C078D538451FD57B8AFE3D6191321ECC1B378B939EBC5663CAD4305361` (4 entries; front controller expects `$appBase` placeholder).
- Both ZIPs downloaded to the private directory; `backend-app.zip` extracted to `/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend/` — PASS.

### MySQL — PARTIAL PASS
- Created in hPanel: database `u601308294_taisar_prod`, user `u601308294_taisar_app`, external connections Off.
- Hostinger-generated password was used only in the browser session and was never printed, committed or stored in the repository.
- Database backup before migrations: NOT APPLICABLE (migrations never ran).
- Migrations: NOT RUN.

### Blocker — inode limit
- Hostinger File Manager reported: **“Inode limit reached. Delete some files to upload, create or copy files.”**
- Plan usage: **440K / 400K inodes**.
- Consequence: could not create `public_html/api/` or write the private `.env`; therefore no `APP_KEY`, no `php artisan migrate`, no `/api/health`.
- Do **not** delete backups, source archives or required files to free inodes without owner approval. Owner action: remove genuinely disposable files or move to a plan/runtime with sufficient inodes (preferably VPS for full stack).
- Malware scanning remains fail-closed; uploads must not be reported as working.

### Backend status summary
| Item | Status |
|---|---|
| Database created | PASS |
| Dedicated DB user created | PASS |
| Private Laravel app extracted | PASS |
| API public files in `public_html/api/` | FAIL (inode limit) |
| `.env` / APP_KEY | NOT VERIFIED |
| Migrations applied | NOT VERIFIED |
| `/api/health` database-connected | NOT VERIFIED |
| Frontend still functional | PASS |
| Credentials exposed | NO |
