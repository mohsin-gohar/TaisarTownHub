# ENVIRONMENT_AND_DOCUMENTATION_RECONCILIATION

## Current truth in this working tree

Architecture is **not changed**: Hostinger React SPA + Laravel 12 + MariaDB. No D1, no second app DB, no VPS migration, no Sanctum/React/Laravel replacement. `eventshub.site` untouched. **No production `.env`, `APP_KEY`, secret, or `.env` backup was read/written/printed.** `APP_KEY` untouched. One `php artisan migrate:fresh --seed --force` was run only against a brand-new empty local E2E database `taisartownhub_e2e_20261204` on port 3307, after verifying the schema did not already exist. No existing database was reset; no `db:wipe`, `DROP DATABASE`, production restore, or customer deletion. No paid resource / payment enabled. No force-push / history rewrite.

### API base URL — `FIXED`
- `frontend/src/services/api.ts`: `VITE_API_URL || (PROD ? '/api' : 'http://127.0.0.1:8080/api')`. Production same-origin `https://taisartownhub.com/api`. No `https://api.taisartownhub.com/api` fallback. No wildcard CORS.
- `frontend/.env.example` local + comment `https://taisartownhub.com/api (or omit for same-origin /api)`.
- `frontend/.env.production.example` `VITE_API_URL=https://taisartownhub.com/api`, `VITE_APP_MODE=production`, `VITE_PUBLIC_DEMO_DATA=false`, `VITE_SITE_URL=https://taisartownhub.com`, `VITE_DEMO_PIN=`.
- `frontend/vercel.json` + root `vercel.json`: separate Vercel option still rewrites `/api/:path*` to `https://api.taisartownhub.com/api/:path*`; CSP `connect-src 'self' https://api.taisartownhub.com`. **Not canonical Hostinger production template.** Hmm — conflicts with same-origin requirement for Vercel-only deploys; but fallback + Hostinger template are same-origin. **REVIEWED; not removing separate optional Vercel template.** 
- Backend `.env.example` / `.env.production.example`: `APP_URL=https://taisartownhub.com`, `FRONTEND_URL=https://taisartownhub.com`, `CORS_ALLOWED_ORIGINS=https://taisartownhub.com,https://www.taisartownhub.com`, `SANCTUM_STATEFUL_DOMAINS=taisartownhub.com,www.taisartownhub.com`. Vercel entries removed from canonical backend examples. Local overrides documented. **No `CORS_ALLOWED_ORIGINS=*`.** APP_URL local `http://127.0.0.1:8080`.
- Laravel `APP_API_PREFIX` etc not changed in production `.env`; `phpunit.xml` test-only `APP_KEY` (already in repo, not production) untouched. `APP_KEY=` placeholder in `.env.example`. `APP_KEY` not regenerated. **`composer setup` no longer invokes `artisan key:generate`; `post-create-project-cmd` no longer invokes it; `.env.example`/`.env.production.example` no longer instruct key generation.**

### Payments — `FIXED` + `PENDING OWNER DECISION`
- `PAYMENTS_ENABLED=false` added to `backend/.env.example`, `backend/.env.production.example`. `backend/config/payments.php` default false. Gate applied. Stripe/Flutterwave key vars remain **blank**. `PaymentConfigurationTest` template check retained. `VITE_PAYMENT_PROVIDER`/`VITE_STRIPE_PUBLIC_KEY` frontend optional not used for a checkout. Online payments owner-only; no enable.

### Storage / scanner — `BLOCKED`; **not changed**
- `AGENCY_DOCUMENTS_DISK=documents`. `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true`, `MALWARE_SCANNER=clamav`. `FILESYSTEM_DISK=local` template; `documents` disk private local; `r2` disk private; `AGENCY_DOCUMENTS_DISK=r2` optional only after `r2:smoke`. **No `.env` change.**
- Canonical architecture says private R2 bytes only; current template does **not** prove R2 enabled. **BLOCKED** no R2. Remote scanner opt-in `MALWARE_SCANNER=remote` + `MALWARE_REMOTE_*`; default `clamav`; fail-closed preserved. **BLOCKED** no remote scanner. No `proc_open` production claim. `MALWARE_SCAN_ENABLED=false` **only** in `phpunit.xml` test environment; production docs require true. `MALWARE_SCAN_FAIL_CLOSED=false` test override only.
- `R2_*` / `CLAMAV_*` secrets not in repo. No `R2_URL` public. No printing.

### Hostinger shared vs VPS (FIXED)
- ackend/.env.hostinger-shared.example + deployment/hostinger/backend.env.example + deployment/hostinger-vps/.env.example. Shared: no Redis/Docker/ClamAV persistent worker. QUEUE_CONNECTION=database, CACHE_STORE=database, SESSION_DRIVER=database. ackend/.env.production.example no edis. Optional VPS preserved. No production secrets.
- composer.json setup no key:generate, no migrate --force; post-create-project-cmd no migrate/key:generate. .env.example no key-gen. AUDIT/HOSTINGER_*.
- **Google OAuth FIXED:** canonical GOOGLE_REDIRECT_URI=https://taisartownhub.com/api/auth/google/callback. Not provider-created.
- **Malware defaults FIXED:** malware.enabled=true, ail_closed=true; scanner=clamav. phpunit.xml forces disabled test-only. ### Tests
- Backend tests use `phpunit.xml` test-only `APP_KEY`; full suite ran with `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=taisartownhub_dc_test_20261204`, local test root account. **Not production.** A separate Playwright API DB `taisartownhub_e2e_20261204` was created empty and seeded using `migrate:fresh --seed --force`; no existing local data was wiped.
- `RefreshDatabase` migrations; harmless fixtures; no real customer rows.

### Historical docs conflict
Many `AUDIT/*` + root reports contain old claims (e.g. `https://api.taisartownhub.com`, `AGENCY_DOCUMENTS_DISK` unset, `PROPERTY saved locally`, `PAYMENTS` enabled, `PRODUCTION_DEPLOYED`, `100%`, `0 blockers`, `NOT READY`, `no payment`, etc.) Not trusted. **Not rewritten** in full. Current truth = this reconciliation + `DATA_PERSISTENCE_SOURCE_OF_TRUTH.md` + `FINAL_FUNCTIONAL_GAP_REPORT.md` + `FINAL_ACCEPTANCE_MATRIX.md`. 
- `TAISARTOWNHUB_FINAL_COMPLETION_REPORT.md` historical sections preserved; a correction section appended with current honest status. `FINAL_TAISARTOWNHUB_COMPLETION_REPORT.md` (separate root file) **not** canonical; not reverified. 
- `AUDIT/FILE_BY_FILE_LEDGER.md` regenerated from current Git tree. 
- `SECURITY_RELEASE_PLAN_CSRF_ZERO_TRUST.md` prepared, not executed.

### Not reconciled (honest)
- `frontend/vercel.json`, root `vercel.json`, Docker, Hostinger production env **templates** inspect show `https://api.taisartownhub.com` rewrite; `HOSTINGER_*`, `README`, `FINAL_*` may still mention `https://api.taisartownhub.com`. Canonical Hostinger production template + fallback are same-origin. **PENDING** full docs scrub.
- `backend/.env.example` `FILESYSTEM_DISK=local`, `documents` local. **CONFLICT** with "private R2 bytes only" while R2 blocked; no change. 
- Finance source-of-truth conflict documented; **PENDING OWNER DECISION**.
- `STRIPE_KEY` name in `services.php` + `STRIPE_WEBHOOK_SECRET` in `.env.example`; `services.stripe.webhook=env('STRIPE_WEBHOOK_SECRET')`; `PaymentController` reads `config('services.stripe.webhook')`. **REVIEWED**; no secret value printed. 
