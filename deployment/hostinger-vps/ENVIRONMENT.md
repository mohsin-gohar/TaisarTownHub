# Environment & Secrets (Hostinger VPS / Docker Compose)

## Rules
- Store secrets in `/opt/taisartownhub/.env` (or chosen app dir) on the VPS only.
- `chmod 600 .env`; owner root or dedicated deploy user.
- Never commit `.env`. Never print secrets in logs.
- Generate `APP_KEY` once for a new install **before** `docker compose config`, because compose requires APP_KEY. Use:
  ```bash
  cp deployment/hostinger-vps/.env.example .env
  chmod 600 .env
  # fill required secrets, leave APP_KEY empty
  bash deployment/hostinger-vps/generate-app-key.sh
  ```
  The script uses a cryptographically secure random source, writes a Laravel-compatible `base64:` key to `.env`, refuses to overwrite an existing non-empty key, and does not print the key.
- **Never regenerate APP_KEY during routine deployment.** Preserve it forever for the installation.
- Rotate secrets only with an explicit, planned procedure.

## Required variables
| Variable | Purpose | Notes |
|---|---|---|
| `APP_KEY` | Laravel encryption key | Required. Preserve forever for existing data. |
| `DB_ROOT_PASSWORD` | MySQL root password | >=20 chars, letters+digits, unique. |
| `DB_DATABASE` | App DB name | default `taisartownhub` |
| `DB_USERNAME` | App DB user | default `taisar` |
| `DB_PASSWORD` | App DB password | >=20 chars, letters+digits, unique. |
| `REDIS_PASSWORD` | Redis auth | >=20 chars, letters+digits, unique. |

`preflight.sh` rejects weak/default values, secrets containing common words
(`password`, `secret`, `changeme`, `taisar`, ...), non-distinct DB/Redis
passwords, and `.env` permissions other than `600`.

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

Compose hardcodes malware scanning enabled + fail-closed and sets
`RUN_MIGRATIONS=false` on backend/worker/scheduler. Do not rely on an ignored
`.env` override for these; `preflight.sh` verifies the rendered Compose config
and fails closed if any of those invariants is missing.

## Filesystem permissions
- `.env`: 600
- deployment scripts: 750
- backup dir: 700, owned by root/deploy user. Default: `/var/backups/taisartownhub` (outside git checkout). Configurable via `BACKUP_ROOT`, but must not be inside repo.
- `nginx/ssl/releases/<id>/fullchain.pem`: 644; `.../privkey.pem`: 600;
  release directory `700`; `nginx/ssl/current` is a symlink to one release.
- Docker volumes manage internal app data; host backup exports must be protected.

## TLS
- Run `deployment/hostinger-vps/tls-bootstrap.sh` only after DNS A records for
  `taisartownhub.com`, `www.taisartownhub.com` and `api.taisartownhub.com` point
  to the VPS.
- Never commit certificates/private keys. Never print private key contents.
- Never delete the last known-good release under `nginx/ssl/releases/`.
- Renew with `tls-renew.sh` (single systemd timer); it restores nginx on
  failure/INT/TERM, including failures after the atomic symlink switch.
  See `INSTALL.md` for the dry-run and timer procedure.
