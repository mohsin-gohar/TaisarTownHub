# AUDIT — HOSTINGER DEPLOYMENT GUIDE

**Not executed. No production deploy. No secrets. No production `.env` read. No `APP_KEY`. No DNS. No production DB migration. No force-push.** Release **NO-GO** until owner verifies. Canonical `https://taisartownhub.com`, API `https://taisartownhub.com/api`, fallback `/api`.

## Profiles
- **Shared:** `backend/.env.hostinger-shared.example`, `deployment/hostinger/backend.env.example`, root Hostinger `public_html`; PHP 8.3; MariaDB; no Redis/Docker/ClamAV persistent worker assumed. `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`.
- **Optional VPS:** `deployment/hostinger-vps/.env.example`, `deployment/hostinger-vps/`. Redis etc only after verified. Separate `AUDIT/HOSTINGER_DEPLOYMENT_READINESS.md`.
- **Optional Vercel/VPS frontend** `frontend/vercel.json`/root `vercel.json` are not canonical shared Hostinger. `VITE_API_URL` + `/api`.

## Safe steps (owner-authorized only; NOT executed here)
1. **Backup** DB + `storage` + `.env` outside webroot; verify; do not print secrets. 2. Preserve user work; no reset/clean/force. 3. Use separate staging.
4. `composer install --no-dev --optimize-autoloader --no-interaction --no-scripts`; `php artisan package:discover`. If `proc_open` disabled, stop; don't fake. 5. `npm ci && npm run build`; output `frontend/dist`; `VITE_API_URL=https://taisartownhub.com/api`, `VITE_APP_MODE=production`, `VITE_PUBLIC_DEMO_DATA=false`, `VITE_SITE_URL`, `VITE_DEMO_PIN=`.
6. Backend `.env` secure; `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `FRONTEND_URL`, `DB_*`, `APP_KEY` out-of-band, `PAYMENTS_ENABLED=false`, `AGENCY_DOCUMENTS_DISK=documents`, `MALWARE_*`, `FILE_VAULT_ENCRYPTION=true`, `MAIL_*`. `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`. No wildcard.
7. Writable `storage/`, `storage/app/private`, `storage/app/private/documents`, `quarantine`, `storage/logs`, `bootstrap/cache`; not webroot. `php artisan storage:link` only if needed; private docs not public.
8. **Migration NOT automatic.** `composer setup` no migrate; `composer.json` no key-generate. After backup + explicit authorization + isolated dry-run: `php artisan migrate --force`. Never `migrate:fresh`, `db:wipe`, `DROP`, restore production. Additive. 9. `php artisan optimize:clear`, `config:cache`, `route:cache`, `view:cache`, `event:cache`, `queue:restart`. (Do not print env.)
10. **Queue/scheduler only if CLI allowed.** `* * * * * php artisan schedule:run`. Optional `queue:work database --stop-when-empty --tries=3 --timeout=45 --max-time=50`. No Supervisor assumption. No fake async.
11. **Malware.** Separate private ClamAV or `MALWARE_SCANNER=remote` + `MALWARE_REMOTE_*`, TLS, HMAC, timeouts. Keep fail-closed. No disable. No fake scanner. **BLOCKED** without infra.
12. **R2.** Provision private bucket + `R2_*`, `AGENCY_DOCUMENTS_DISK=documents`, run safe `r2:smoke`, real upload/download byte check. No public URL. **BLOCKED**. No fake.
13. **Google OAuth.** Register `https://taisartownhub.com/api/auth/google/callback`. No provider setup.
14. **Payments.** Keep off. no enable.
15. **Verify** `/up`, `/api/health`, `/api/v1/health`, HTTPS, CSRF, CORS, tenant, MFA, login, property, upload fail-closed 422, no unscanned clean, no secrets. no production customer test data. 
16. **Rollback** `AUDIT/HOSTINGER_ROLLBACK_GUIDE.md`.
