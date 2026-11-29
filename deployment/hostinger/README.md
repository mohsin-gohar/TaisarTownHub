# Hostinger Premium deployment packages — index

> **Authoritative full-stack production target:** `deployment/hostinger-vps/` (Docker Compose on Hostinger VPS).
> **This folder:** Hostinger Premium shared hosting static frontend staging only. Premium shared hosting is **not** a full-stack production target for Laravel API + MySQL + Redis + ClamAV + workers + scheduler + private vault.

Generated earlier from branch `deploy/production-20261129` (`b99b907`); packages may be rebuilt from current branch via `build-packages.ps1`. Verify source SHA before upload.

## Ready-to-upload files

| File | Destination on Hostinger | Notes |
|---|---|---|
| `frontend-upload.zip` | site `public_html/` | Static React build + `.htaccess`; contents at archive root (no nested `dist/`) |
| `backend-app.zip` | private dir outside `public_html`, e.g. `<home>/taisartownhub-backend/` | Laravel app + production-only `vendor/`; no real `.env`, no tests, no dev deps |
| `backend-public.zip` | `<site>/public_html/api/` | ONLY Laravel `public/` files; patch `$appBase` in `index.php` after extraction |

## Templates and documentation

- `frontend.env.example` — public Vite variables only
- `backend.env.example` — Laravel variables, no real secrets (DB values from hPanel)
- `HOSTINGER_DEPLOYMENT_GUIDE.md` — exact staging layout + steps + domain switching policy
- `HOSTINGER_ENV_VARIABLES.md` — every variable classified
- `HOSTINGER_COMPATIBILITY_REPORT.md` — Premium shared capability audit + ClamAV blocker
- `HOSTINGER_SMOKE_TESTS.md` — staging verification checklist
- `ROLLBACK.md` — backup/restore instructions
- `build-packages.ps1` — reproducible local rebuild of all three ZIPs

## Verification performed locally

- `npm ci` + `npm run build` ✅ (29 prerendered pages)
- `npm run lint` (tsc --noEmit) ✅; `npm test` ✅ 160/160; `check:bundle` ✅
- Built JS scanned: no localhost API URL, no backend secret strings
- `composer validate` ✅; `composer install --no-dev --prefer-dist --optimize-autoloader` ✅
- ZIP structure verified: no nested `dist/dist` / `backend-app/` prefix, no `.env`, no tests, no node_modules
- Staged packages scanned for local secret values: 0 hits

## Not performed

- No Hostinger upload, DNS change, domain reassignment, Web App deletion, migration on a
  live DB, or GitHub push was performed in this preparation session.
