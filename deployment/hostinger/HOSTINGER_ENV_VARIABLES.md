# Hostinger Premium — Environment Variable Classification

Scope: `deployment/hostinger/frontend.env.example` (public Vite vars) and
`deployment/hostinger/backend.env.example` (Laravel vars). No real secrets appear here.

Classification keys: **R**=required in production, **O**=optional, **F**=feature-dependent,
**H**=value supplied by Hostinger hPanel, **S**=secret (never commit / never in frontend).

## Frontend (public — shipped in JS bundle)

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `VITE_API_URL` | R | `/api` (same-origin root-domain API; override only after a separate API host is live) | No | No |
| `VITE_APP_MODE` | R | `production` (hardened fallback is also baked in code) | No | No |
| `VITE_SITE_URL` | R (SEO) | `https://taisartownhub.com` | No | No |
| `VITE_DEMO_PIN` | F | empty in production | Yes | No |

Not consumed by source: `VITE_APP_NAME`, `VITE_APP_ENV`, `VITE_APP_VERSION`,
`VITE_FIREBASE_*`, `VITE_PAYMENT_PROVIDER` (payments are cash-only) — omitted from the
production template.

## Backend — Laravel core (required)

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `APP_NAME` | R | `TaisarTownHub API` | No | No |
| `APP_ENV` | R | `production` | No | No |
| `APP_KEY` | R / S | generate on server with `php artisan key:generate --force`; never overwrite a live key | No | **Yes** |
| `APP_DEBUG` | R | `false` | No | No |
| `APP_URL` | R | `https://taisartownhub.com` (same-origin root; Laravel API paths are under `/api`) | No | No |
| `FRONTEND_URL` | R | `https://taisartownhub.com` (password reset / verification / OAuth links) | No | No |
| `BCRYPT_ROUNDS` | R | `12` | No | No |
| `LOG_CHANNEL` / `LOG_STACK` / `LOG_LEVEL` / `LOG_DAILY_DAYS` | R | `stack` / `daily` / `warning` / `14` | No | No |

## Backend — database (Hostinger-provided)

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `DB_CONNECTION` | R | `mysql` | No | No |
| `DB_HOST` | R / H | hPanel → MySQL Databases (often `localhost`, confirm) | No | No |
| `DB_PORT` | R / H | `3306` | No | No |
| `DB_DATABASE` | R / H | database name created in hPanel | No | No |
| `DB_USERNAME` | R / H | dedicated app user (never MySQL root) | No | No |
| `DB_PASSWORD` | R / H / S | generated in hPanel | No | **Yes** |

## Backend — auth, CORS, session

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `CORS_ALLOWED_ORIGINS` | R | `https://taisartownhub.com,https://www.taisartownhub.com` | No | No |
| `SANCTUM_STATEFUL_DOMAINS` | R | `taisartownhub.com,www.taisartownhub.com` | No | No |
| `SANCTUM_TOKEN_PREFIX` | O | `tth_` | Yes | No |
| `SESSION_SECURE_COOKIE` | R | `true` (HTTPS only) | No | No |
| `SESSION_DRIVER` | R | `database` (no Redis on Premium shared) | No | No |
| `SESSION_LIFETIME` | O | `120` | Yes | No |
| `SESSION_DOMAIN` | O | blank (cookie scoped to API host) | Yes | No |
| `TRUSTED_PROXIES` | R | real proxy CIDR from Hostinger, else `127.0.0.1` | No | No |

## Backend — storage, cache, queue, Redis

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `CACHE_STORE` | R | `database` | No | No |
| `QUEUE_CONNECTION` | R | `database` + cron worker (see compatibility report) | No | No |
| `FILESYSTEM_DISK` | O | `local` | Yes | No |
| `BROADCAST_CONNECTION` | O | `log` | Yes | No |
| `REDIS_*` | F | blank/optional — Redis daemon not available on Premium shared | Yes | `REDIS_PASSWORD` is **S** if ever set |

## Backend — mail, payments, OAuth, monitoring, vault, scanner

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `MAIL_MAILER` | F | `log` until SMTP mailbox is configured; reset-password / email-verification / saved-search alerts need SMTP | Yes | No |
| `MAIL_SCHEME` / `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` | F | from Hostinger mailbox settings | Yes | `MAIL_USERNAME` is **S** |
| `MAIL_PASSWORD` | F / S | mailbox password | Yes | **Yes** |
| `MAIL_FROM_ADDRESS` | R | `noreply@taisartownhub.com` | No | No |
| `MAIL_FROM_NAME` | O | `TaisarTownHub API` | Yes | No |
| `STRIPE_KEY` / `STRIPE_SECRET` / `STRIPE_WEBHOOK_SECRET` | F / S | blank — payments cash-only | Yes | **Yes** |
| `FLUTTERWAVE_*` | F / S | blank — not activated | Yes | **Yes** |
| `GOOGLE_CLIENT_ID` / `GOOGLE_REDIRECT_URI` | F | blank — optional login | Yes | No |
| `GOOGLE_CLIENT_SECRET` | F / S | blank | Yes | **Yes** |
| `SENTRY_DSN` / `LOGROCKET_APP_ID` | F | blank — optional monitoring | Yes | No |
| `FILE_VAULT_ENCRYPTION` | R | `true` (vault key derived from `APP_KEY`) | No | No |
| `VAULT_QUARANTINE_RETENTION_DAYS` | O | `30` | Yes | No |
| `MALWARE_SCAN_ENABLED` / `MALWARE_SCAN_FAIL_CLOSED` | R | `true` / `true` — must NOT be disabled | No | No |
| `CLAMSCAN_COMMAND` / `CLAMD_SOCKET` | F | `clamscan` / `127.0.0.1:3310` | Yes | No |
| `TENANT_ISOLATION_MODE` / `DEFAULT_TENANT_ID` / `TENANT_KEY_HEADER` | O | `database` / `taisar-town-hub` / `X-Agency-Id` | Yes | No |
| `AWS_*` | F / S | blank — local private disks | Yes | `AWS_SECRET_ACCESS_KEY` is **Yes** |

## Backend — optional Clerk identity (additive to Sanctum; default OFF)

| Variable | Class | Exact value / source | Blank safe? | Secret |
|---|---|---|---|---|
| `CLERK_AUTH_ENABLED` | F | `false`; do not enable until production acceptance | Yes | No |
| `CLERK_ALLOW_PRODUCTION` | F | `false`; production guard, owner approval required | Yes | No |
| `CLERK_SECRET_KEY` | F / S | Clerk Production instance secret key | Yes while disabled | **Yes** |
| `CLERK_PUBLISHABLE_KEY` | F | Clerk Production instance publishable key | Yes while disabled | No |
| `CLERK_JWT_ISSUER` | F | Exact Frontend API issuer from Clerk Production settings | Yes while disabled | No |
| `CLERK_JWKS_URL` | O | Issuer JWKS endpoint; may use verifier default | Yes | No |
| `CLERK_AUTHORIZED_PARTIES` | F | Exact browser origins, normally root + www domains | Yes while disabled | No |
| `CLERK_JWT_AUDIENCE` | O | Only if a JWT audience is configured | Yes | No |
| `CLERK_WEBHOOK_SIGNING_SECRET` | F / S | Clerk webhook endpoint signing secret | Yes while disabled | **Yes** |
| `CLERK_JWKS_CACHE_TTL` / `CLERK_CLOCK_SKEW_SECONDS` | O | `3600` / `60` | Yes | No |
| `VITE_CLERK_PUBLISHABLE_KEY` | F | Same Clerk Production publishable key; frontend build-time value | Yes while disabled | No |

Keep the backend flags false until the production publishable/secret keys, issuer,
authorized parties and webhook are configured and an end-to-end login/MFA/RBAC test
passes. Never place `CLERK_SECRET_KEY` or `CLERK_WEBHOOK_SIGNING_SECRET` in Vite,
a public ZIP, browser code, or Git.

## Root Docker variables (not used in this Premium shared deployment)

`DB_ROOT_PASSWORD`, `DB_PASSWORD` (compose), `APP_KEY`, `REDIS_PASSWORD` only used by
`docker-compose.yml`; never place them in frontend or in the shared-hosting `.env`.
