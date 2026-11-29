# Phase 11.6 — TLS & HTTPS Security Readiness

Status: **PARTIALLY VERIFIED** (config prepared; certificate automation NOT VERIFIED)

## Scope inspected

- `nginx/nginx.conf`, `vercel.json`, `backend/config/{app,cors,session,sanctum}.php`, `backend/.env.example`, `docs/PHASE_6_DNS_TLS_VERIFICATION.md`.

## Configured requirements (verified in source)

| Control | Evidence | Status |
|---------|----------|--------|
| Frontend HTTPS | apex/www/Vercel serve 200 over HTTPS (read-only HEAD) | VERIFIED |
| Backend HTTPS | nginx 443 server block for `api.taisartownhub.com` with TLS 1.2/1.3; host DNS currently NXDOMAIN | PREPARED / BLOCKED |
| HTTP→HTTPS redirect | nginx `:80` block `return 301 https://$host$request_uri`, with `/healthz` exempt | VERIFIED (config) |
| Certificate files | `ssl_certificate /etc/nginx/ssl/fullchain.pem`; compose mounts `./nginx/ssl:/etc/nginx/ssl:ro` | BLOCKED — certs owner-supplied |
| HSTS | `Strict-Transport-Security: max-age=31536000; includeSubDomains` always | VERIFIED (config) |
| Security headers | X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, COOP | VERIFIED |
| CSP | nginx + `vercel.json` CSP restricting scripts/connect-src to API host | VERIFIED (config) |
| CORS | `config/cors.php` exact origins from `CORS_ALLOWED_ORIGINS`, no wildcard, credentials supported; nginx map reflects only known origins | VERIFIED |
| Trusted proxies | `TRUSTED_PROXIES` env (compose default `172.16.0.0/12,192.168.0.0/16`) | VERIFIED (config) |
| Secure cookies | `SESSION_SECURE_COOKIE=true` in backend `.env.example` and compose | VERIFIED (config) |
| Private file authorization | `SecureFileStore::response()` after controller auth/scope/audit; `Content-Disposition` sanitized; `Cache-Control: private, no-store` | VERIFIED |
| nginx syntax | `nginx -t` | NOT TESTED — nginx binary unavailable |

## Blocked / owner actions

1. Obtain/install TLS certificate for `taisartownhub.com`, `www`, and `api.` subdomain into `nginx/ssl/`.
2. Confirm provider certificate automation (Let's Encrypt/renewal) — **NOT VERIFIED**.
3. Resolve `api.taisartownhub.com` DNS before TLS can serve the backend.
4. Re-run read-only HTTPS checks after provisioning.

## Non-actions

No certificate issued, installed, renewed, or replaced. No real DNS/TLS settings altered.
