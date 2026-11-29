# Environment & Secrets (Hostinger VPS / Docker Compose)

## Rules
- Store secrets in `/opt/taisartownhub/.env` (or chosen app dir) on the VPS only.
- `chmod 600 .env`; owner root or dedicated deploy user.
- Never commit `.env`. Never print secrets in logs.
- Generate `APP_KEY` once for a new install: `docker compose run --rm backend php artisan key:generate --show` then store it. **Never regenerate on routine redeploy.**
- Rotate secrets only with an explicit, planned procedure.

## Required variables
| Variable | Purpose | Notes |
|---|---|---|
| `APP_KEY` | Laravel encryption key | Required. Preserve forever for existing data. |
| `DB_ROOT_PASSWORD` | MySQL root password | Strong random. |
| `DB_DATABASE` | App DB name | default `taisartownhub` |
| `DB_USERNAME` | App DB user | default `taisar` |
| `DB_PASSWORD` | App DB password | Strong random. |
| `REDIS_PASSWORD` | Redis auth | Strong random. |

## Production URL/security variables
| Variable | Recommended production value |
|---|---|
| `APP_URL` | `https://api.taisartownhub.com` |
| `FRONTEND_URL` | `https://taisartownhub.com` |
| `VITE_API_URL` | `https://api.taisartownhub.com/api` |
| `VITE_SITE_URL` | `https://taisartownhub.com` |
| `CORS_ALLOWED_ORIGINS` | `https://taisartownhub.com,https://www.taisartownhub.com` |
| `SANCTUM_STATEFUL_DOMAINS` | `taisartownhub.com,www.taisartownhub.com` |
| `TRUSTED_PROXIES` | trusted proxy CIDR/IPs; docker bridge defaults may need adjustment behind host reverse proxy |

## Mail (required for password reset/verification in production)
`MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`.

## Optional integrations (leave empty if unused)
Stripe/Flutterwave/Sentry/LogRocket/GA/Google OAuth keys. Do not enable payment gateways for property cash-only flows.

## Security invariants
- `APP_ENV=production`, `APP_DEBUG=false`
- `MALWARE_SCAN_ENABLED=true`
- `MALWARE_SCAN_FAIL_CLOSED=true`
- `SESSION_SECURE_COOKIE=true`
- `VITE_PUBLIC_DEMO_DATA=false` for real production frontend
- `VITE_APP_MODE=production`

## Filesystem permissions
- `.env`: 600
- deployment scripts: 750
- backup dir: 700, owned by root/deploy user
- Docker volumes manage internal app data; host backup exports must be protected.
