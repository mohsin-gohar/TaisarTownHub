# TaisarTownHub — Hostinger Environment Variables Classification

**Audit branch:** `deploy/production-20261129` (HEAD `c454266`)
**Date:** 2026-11-29

This report classifies **every environment variable found in the repository** into:

1. Required for production
2. Optional
3. Required only if a particular feature is enabled
4. Not required / obsolete
5. Secret — must never be committed
6. Public frontend variable

For each variable: name, frontend/backend, required/optional, exact value or source, whether it can safely remain blank, whether it contains a secret.

---

## 1. Frontend variables (`VITE_*`) — consumed by `frontend/src`

| Variable | Frontend / Backend | Required for prod | Optional | Exact value / source | Safe to be blank | Secret |
|---|---|---|---|---|---|---|
| `VITE_API_URL` | Frontend | **Required** | No | Production: `https://api.taisartownhub.com/api` | No | No (public) |
| `VITE_APP_MODE` | Frontend | **Required** | No | `public` \| `demo` \| `production` → production | No | No (public) |
| `VITE_SITE_URL` | Frontend | **Required** (SEO) | No | `https://taisartownhub.com` (fallback hard-coded in `src/config/seo.ts`) | No | No (public) |
| `VITE_DEMO_PIN` | Frontend | Only if demo build | Yes | Empty for production | Yes (production) | No (public speed bump) |
| `VITE_DEMO_MODE` | Frontend | Only if legacy demo | Yes | `true` enables demo | Yes | No |
| `VITE_FIREBASE_API_KEY` | Frontend | Only if Firebase enabled | Yes | Not configured | Yes | No (public) |
| `VITE_FIREBASE_AUTH_DOMAIN` | Frontend | Only if Firebase enabled | Yes | Not configured | Yes | No |
| `VITE_FIREBASE_PROJECT_ID` | Frontend | Only if Firebase enabled | Yes | Not configured | Yes | No |
| `VITE_FIREBASE_STORAGE_BUCKET` | Frontend | Only if Firebase enabled | Yes | Not configured | Yes | No |
| `VITE_FIREBASE_MESSAGING_SENDER_ID` | Frontend | Only if Firebase enabled | Yes | Not configured | Yes | No |
| `VITE_FIREBASE_APP_ID` | Frontend | Only if Firebase enabled | Yes | Not configured | Yes | No |
| `VITE_STRIPE_PUBLIC_KEY` | Frontend | Only if Stripe checkout enabled | Yes | Not configured (cash-only) | Yes | No (publishable key) |
| `VITE_SENTRY_DSN` | Frontend | Only if Sentry enabled | Yes | Not configured | Yes | No (DSN is public) |
| `VITE_GA_MEASUREMENT_ID` | Frontend | Only if GA enabled | Yes | Not configured | Yes | No |
| `VITE_LOGROCKET_APP_ID` | Frontend | Only if LogRocket enabled | Yes | Not configured | Yes | No |
| `VITE_PAYMENT_PROVIDER` | Frontend | Only if payments enabled | Yes | `stripe` in template — **not consumed by source; cash-only business** | Yes | No |
| `VITE_SUBSCRIPTION_API_URL` | Frontend | Only if SaaS billing UI enabled | Yes | Not configured | Yes | No |
| `VITE_DEFAULT_AGENCY_ID` | Frontend | Only if single-agency mode | Yes | Not configured | Yes | No |

**Findings (frontend):**

- `VITE_API_URL`, `VITE_APP_MODE`, `VITE_DEMO_PIN`, `VITE_SITE_URL` are the only variables read in source (`frontend/src/services/api.ts`, `frontend/src/config/appMode.ts`, `frontend/src/config/seo.ts`).
- `VITE_APP_NAME`, `VITE_APP_ENV`, `VITE_APP_VERSION` are **declared in `frontend/.env.production` / `frontend/.env.example` but never referenced in source** → obsolete / dead for the frontend.
- `VITE_DEMO_MODE` is a legacy alias of `VITE_APP_MODE` (explicit `true` only).
- No Laravel/backend secrets may ever be placed in `VITE_*` variables — none should be.

## 2. Backend variables (`APP_*`, `DB_*`, `REDIS_*`, etc.) — consumed via `env()` in Laravel config

### 2.1 Required for production (backend)

| Variable | Backend | Required for prod | Exact value / source | Safe to be blank | Secret |
|---|---|---|---|---|---|
| `APP_ENV` | Backend | **Required** | `production` | No | No |
| `APP_KEY` | Backend | **Required** | `base64:...` generated via `php artisan key:generate --force` | No | **Yes** |
| `APP_DEBUG` | Backend | **Required** | `false` | No | No |
| `APP_URL` | Backend | **Required** | `https://api.taisartownhub.com` | No | No |
| `APP_NAME` | Backend | Recommended | `TaisarTownHub API` | No | No |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` / `APP_FAKER_LOCALE` | Backend | Optional | `en` | Yes | No |
| `APP_MAINTENANCE_DRIVER` | Backend | Optional | `file` | Yes | No |
| `BCRYPT_ROUNDS` | Backend | Required (prod ≥ 10) | `12` | No | No |
| `LOG_CHANNEL` / `LOG_STACK` / `LOG_LEVEL` / `LOG_DEPRECATIONS_CHANNEL` / `LOG_DAILY_DAYS` | Backend | Required | `stack` / `daily` / `warning` / `null` / `14` | No | No |

### 2.2 Database

| Variable | Backend | Required for prod | Exact value / source | Safe to be blank | Secret |
|---|---|---|---|---|---|
| `DB_CONNECTION` | Backend | **Required** | `mysql` | No | No |
| `DB_HOST` | Backend | **Required** | Hostinger MySQL host (e.g. `127.0.0.1` or `sxxxx-mysql.hostinger.com`) | No | No |
| `DB_PORT` | Backend | **Required** | `3306` | No | No |
| `DB_DATABASE` | Backend | **Required** | `taisartownhub` | No | No |
| `DB_USERNAME` | Backend | **Required** | Dedicated app user (never `root`) | No | No |
| `DB_PASSWORD` | Backend | **Required** | User-generated secret | No | **Yes** |
| `DB_ROOT_PASSWORD` | Backend | Docker compose only | Generated secret | Yes (unused outside compose) | **Yes** |
| `DB_URL` | Backend | Optional | Not used | Yes | No |

### 2.3 Session / cache / queue / broadcast / filesystem

| Variable | Backend | Required for prod | Exact value / source | Safe to be blank | Secret |
|---|---|---|---|---|---|
| `SESSION_DRIVER` | Backend | **Required** | `redis` (or `database`) | No | No |
| `SESSION_SECURE_COOKIE` | Backend | **Required** | `true` (HTTPS) | No | No |
| `SESSION_LIFETIME` | Backend | Optional | `120` minutes | Yes | No |
| `SESSION_DOMAIN` | Backend | Optional | `.taisartownhub.com` (cookie domain) | Yes | No |
| `SESSION_CONNECTION` / `SESSION_STORE` / `SESSION_TABLE` / `SESSION_COOKIE` / `SESSION_PATH` / `SESSION_ENCRYPT` / `SESSION_HTTP_ONLY` / `SESSION_SAME_SITE` / `SESSION_PARTITIONED_COOKIE` | Backend | Optional | Laravel defaults | Yes | No |
| `CACHE_STORE` | Backend | **Required** | `redis` (or `database`) | No | No |
| `QUEUE_CONNECTION` | Backend | **Required** | `redis` + supervised `queue:work`; shared hosting → `sync` | No | No |
| `BROADCAST_CONNECTION` | Backend | Optional | `log` | Yes | No |
| `FILESYSTEM_DISK` | Backend | Optional | `local` | Yes | No |
| `REDIS_CLIENT` | Backend | **Required** (if Redis) | `phpredis` | No | No |
| `REDIS_HOST` | Backend | **Required** (if Redis) | `127.0.0.1` | No | No |
| `REDIS_PORT` | Backend | **Required** (if Redis) | `6379` | No | No |
| `REDIS_PASSWORD` | Backend | **Required** in production (Redis auth) | generated secret | No | **Yes** |
| `REDIS_DB` / `REDIS_CACHE_DB` / `REDIS_PREFIX` / `REDIS_QUEUE` / `REDIS_QUEUE_CONNECTION` / `REDIS_URL` / `REDIS_USERNAME` / `REDIS_CLUSTER` / `REDIS_PERSISTENT` / `REDIS_MAX_RETRIES` / `REDIS_BACKOFF_*` | Backend | Optional | Defaults | Yes | No |

### 2.4 CORS / Sanctum / proxy / SPA origin

| Variable | Backend | Required for prod | Exact value / source | Safe to be blank | Secret |
|---|---|---|---|---|---|
| `CORS_ALLOWED_ORIGINS` | Backend | **Required** | `https://taisartownhub.com,https://www.taisartownhub.com` (no localhost, no `*`) | No | No |
| `SANCTUM_STATEFUL_DOMAINS` | Backend | **Required** | `taisartownhub.com,www.taisartownhub.com` (+ legacy `taisartownhub.vercel.app` pending confirmation) | No | No |
| `FRONTEND_URL` | Backend | **Required** | `https://taisartownhub.com` (links in mail) | No | No |
| `TRUSTED_PROXIES` | Backend | **Required** | Hostinger/LB proxy CIDRs; e.g. `127.0.0.1` when nginx→PHP-FPM via socket, or Hostinger proxy IPs | No | No |
| `TRUSTED_HOSTS` | Backend | Optional | `api.taisartownhub.com,taisartownhub.com,www.taisartownhub.com` | Yes | No |
| `AUTH_GUARD` / `AUTH_MODEL` / `AUTH_PASSWORD_BROKER` / `AUTH_PASSWORD_RESET_TOKEN_TABLE` / `AUTH_PASSWORD_TIMEOUT` | Backend | Optional | Framework defaults | Yes | No |

### 2.5 Mail / monitoring / payments / OAuth / storage / tenants / malware / vault

| Variable | Backend | Required for prod | Exact value / source | Safe to be blank | Secret |
|---|---|---|---|---|---|
| `MAIL_MAILER` | Backend | Required for password reset / email verification | `smtp` | No | No |
| `MAIL_SCHEME` | Backend | Conditional | `tls` | No | No |
| `MAIL_HOST` | Backend | Required for SMTP | e.g. `smtp.hostinger.com` | No | No |
| `MAIL_PORT` | Backend | Required for SMTP | `587` (or `465`) | No | No |
| `MAIL_USERNAME` | Backend | Required for SMTP | mailbox user | No | **Yes** |
| `MAIL_PASSWORD` | Backend | Required for SMTP | mailbox password | No | **Yes** |
| `MAIL_FROM_ADDRESS` | Backend | Required | `noreply@taisartownhub.com` | No | No |
| `MAIL_FROM_NAME` | Backend | Optional | `TaisarTownHub API` | Yes | No |
| `MAIL_EHLO_DOMAIN` / `MAIL_URL` / `MAIL_SENDMAIL_PATH` / `MAIL_LOG_CHANNEL` | Backend | Optional | Defaults | Yes | No |
| `STRIPE_KEY` / `STRIPE_SECRET` / `STRIPE_WEBHOOK_SECRET` | Backend | Only if Stripe activated | Blank — cash-only | Yes | **Yes** (secret) |
| `FLUTTERWAVE_PUBLIC_KEY` / `FLUTTERWAVE_SECRET_KEY` / `FLUTTERWAVE_ENCRYPTION_KEY` / `FLUTTERWAVE_WEBHOOK_SECRET` | Backend | Only if Flutterwave activated | Blank — cash-only | Yes | **Yes** |
| `SENTRY_DSN` | Backend | Optional (monitoring) | Not configured | Yes | No (DSN public) |
| `LOGROCKET_APP_ID` | Backend | Optional (monitoring) | Not configured | Yes | No |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` / `AWS_DEFAULT_REGION` / `AWS_BUCKET` / `AWS_URL` / `AWS_ENDPOINT` / `AWS_USE_PATH_STYLE_ENDPOINT` | Backend | Only if S3 disk used | Blank — local private disks | Yes | **Yes** |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` / `GOOGLE_REDIRECT_URI` | Backend | Only if Google OAuth enabled | Blank — optional; redirect `https://api.taisartownhub.com/api/auth/google/callback` | Yes | **Yes** |
| `AGENCY_DOMAIN` | Backend | Optional | `taisartownhub.com` | Yes | No |
| `TENANT_ISOLATION_MODE` / `DEFAULT_TENANT_ID` / `TENANT_KEY_HEADER` | Backend | Optional | `database` / `taisar-town-hub` / `X-Agency-Id` | Yes | No |
| `API_RATE_LIMIT_PER_MINUTE` / `LOGIN_RATE_LIMIT_PER_MINUTE` / `REGISTER_RATE_LIMIT_PER_MINUTE` | Backend | Optional (defaults in code) | `60` / `5` / `3` | Yes | No |
| `MALWARE_SCAN_ENABLED` | Backend | **Required** in production | `true` + real ClamAV | No | No |
| `MALWARE_SCAN_FAIL_CLOSED` | Backend | **Required** in production | `true` (fail closed) | No | No |
| `MALWARE_SCAN_LOG_SKIPPED` | Backend | Optional | `true` | Yes | No |
| `MALWARE_SCANNER` / `CLAMSCAN_COMMAND` / `CLAMD_SOCKET` / `CLAMD_TIMEOUT` | Backend | Conditional | `clamav` / `clamscan` / `127.0.0.1:3310` | Yes | No |
| `FILE_VAULT_ENCRYPTION` | Backend | **Required** (private vault) | `true` (AES-256-GCM via `FileVaultCrypto`) | No | No |
| `VAULT_QUARANTINE_RETENTION_DAYS` | Backend | Optional | `30` | Yes | No |
| `QUARANTINE_DISK` / `PRIVATE_VAULT_DISK` / `VAULT_PATH` | Backend | Optional / possibly obsolete | Not read by `config/vault.php` | Yes | No |
| `SCHEDULER_ENABLED` | Backend | Obsolete | Not a Laravel 12 native var | Yes | No |
| `HORIZON_ENABLED` | Backend | Obsolete | Horizon not installed | Yes | No |
| `OCTANE_SERVER` / `OCTANE_HOST` / `OCTANE_PORT` | Backend | Obsolete | Octane not installed | Yes | No |

## 3. Root / Docker Compose variables

| Variable | Scope | Status |
|---|---|---|
| `APP_KEY` | Root compose | Secret, required |
| `DB_ROOT_PASSWORD` | Root compose | Secret, required |
| `DB_PASSWORD` | Root compose | Secret, required |
| `REDIS_PASSWORD` | Root compose | Secret, required |
| `DB_DATABASE` | Root compose | `taisartownhub` |
| `DB_USERNAME` | Root compose | `taisar` (compose MySQL image user) |
| `FRONTEND_URL` | Root compose | `https://taisartownhub.vercel.app` (legacy) |
| `TRUSTED_PROXIES` | Root compose | `172.16.0.0/12,192.168.0.0/16` |
| `STRIPE_*` / `FLUTTERWAVE_*` / `SENTRY_DSN` / `LOGROCKET_APP_ID` / `GA_MEASUREMENT_ID` / `MAIL_*` / `GOOGLE_*` | Root compose | Optional / integration-gated |

## 4. Backend `.env.testing` variables (test-only)

`APP_ENV=testing`, `APP_DEBUG=false`, `APP_KEY=base64:FCkL…`, `DB_CONNECTION=mysql`, `DB_DATABASE=taisartownhub_test`, `DB_USERNAME=root`, `DB_PASSWORD=root`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `MALWARE_SCAN_ENABLED=false`, `MALWARE_SCAN_FAIL_CLOSED=false` — test-only, never production.

## 5. Naming inconsistencies / duplicates observed

- `VITE_GA_MEASUREMENT_ID` (frontend) vs `GA_MEASUREMENT_ID` (root compose / legacy) vs `VITE_GA_MEASUREMENT_ID` (frontend `.env.example`) — naming drift.
- Backend has both `LOG_CHANNEL=stack/LOG_STACK=daily` and Laravel default naming; fine.
- Backend `.env` has duplicate intent: DB block commented out then re-declared at bottom (`DB_CONNECTION=mysql` … `DB_PASSWORD=root`) — the later block wins, no literal duplicate key.
- Backend `.env` contains invalid UTF-8 (`U+FFFD`) + CRLF line endings → rewrite with clean UTF-8/LF for Hostinger imports.

## 6. Secrets that must NEVER be committed or exposed

- `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `MAIL_PASSWORD`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `FLUTTERWAVE_SECRET_KEY`, `FLUTTERWAVE_ENCRYPTION_KEY`, `FLUTTERWAVE_WEBHOOK_SECRET`, `AWS_SECRET_ACCESS_KEY`, `GOOGLE_CLIENT_SECRET`, `POSTMARK_API_KEY`, `RESEND_API_KEY`, `SLACK_BOT_USER_OAUTH_TOKEN`.
- Frontend: nothing secret — only `VITE_*` public values. Laravel secrets must never be prefixed `VITE_`.
