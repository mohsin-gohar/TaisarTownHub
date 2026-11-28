# Phase 11.5 — Production Environment & Secrets Audit

Status: **VERIFIED (repository) / SECRET PROVISIONING BLOCKED**

## Environment variable inventory (classification)

| Category | Variables (from `.env.example` files / compose) | Status |
|----------|--------------------------------------------------|--------|
| Startup | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG=false`, `APP_URL`, `APP_LOCALE`, `BCRYPT_ROUNDS=12`, `LOG_*` | VERIFIED (placeholders) |
| Database | `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MYSQL_ATTR_SSL_CA` | VERIFIED (no values) |
| Auth | `SANCTUM_STATEFUL_DOMAINS`, `SANCTUM_TOKEN_PREFIX`, `SESSION_*`, `GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI` | VERIFIED (no values; OAuth optional) |
| Private storage | `FILE_VAULT_ENCRYPTION=true`, `AWS_*` (optional S3), `VAULT_QUARANTINE_RETENTION_DAYS` | VERIFIED |
| Background | `QUEUE_CONNECTION`, `CACHE_STORE`, `REDIS_*`, `TRUSTED_PROXIES`, `BROADCAST_CONNECTION` | VERIFIED |
| SMTP | `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_*` | VERIFIED (blank by default in examples) |
| OAuth | `GOOGLE_*` | VERIFIED (blank) |
| Payment providers | `STRIPE_*`, `FLUTTERWAVE_*` | VERIFIED (blank; **not required** — cash/manual ledger preserved) |
| Monitoring | `SENTRY_DSN`, `LOGROCKET_APP_ID` | VERIFIED (blank) |
| Frontend build | `VITE_API_URL`, `VITE_SITE_URL`, `VITE_APP_MODE`, `VITE_DEMO_PIN`, `VITE_FIREBASE_*`, `VITE_STRIPE_PUBLIC_KEY`, `VITE_SENTRY_DSN` | VERIFIED (placeholders) |

## Verification evidence

- `git ls-files | Select-String '\.env'` → only `.env.example`, `backend/.env.example`, `frontend/.env.example` tracked.
- `git check-ignore -v .env backend/.env frontend/.env.local` → ignored by `.gitignore` rules (`.env*`, `!.env.example`, etc.).
- Grep of `backend/app`, `backend/config`, `frontend/src` for `sk_live_`, `AIza`, `password = "..."` → no hits.
- `backend/.env.example` sets `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, exact CORS/Sanctum origins, `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`.
- `ProductionCheck` (local): APP_DEBUG PASS, BCRYPT_ROUNDS 12 PASS, token prefix PASS.
- Vite build PASS — no secrets inlined from placeholders.

## Cautions

- All `VITE_*` variables are inlined into the client bundle. Production must leave `VITE_DEMO_PIN`, `VITE_STRIPE_PUBLIC_KEY` (if unused), and any provider keys empty unless intentionally public.
- `backend/.env.example` has production defaults but `DB_USERNAME=root` placeholder — production runbook requires a least-privilege user instead.
- Secret rotation: `APP_KEY` rotation requires `php artisan vault:encrypt` to rewrite encrypted vault files (documented in `config/vault.php` comments).

## Non-actions

No `APP_KEY` generated or changed. No production credentials viewed, displayed, or written. No unused integration required to have credentials.
