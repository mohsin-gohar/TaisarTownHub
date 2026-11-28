# Final Infrastructure Readiness

## Prepared and locally verified

| Item | Evidence | Status |
|------|----------|--------|
| Docker Compose stack | `docker-compose.yml`: mysql 8.4, redis 7, clamav 1.4, nginx 1.27, php 8.3-fpm, worker, scheduler, migrate service, shared volumes | VERIFIED (config) |
| Nginx config | TLS 1.2/1.3, HSTS, CSP, CORS map, rate limits, 50 MB body limit, `/healthz` | VERIFIED (config); `nginx -t` NOT TESTED (binary absent) |
| Migrations | 58/58 applied locally on disposable MySQL | VERIFIED (local) |
| Production check | `php artisan app:production-check` locally: 22 passed, 1 warning, 0 failures | VERIFIED (local) |
| Frontend build | `npm run build`/prerender 29 pages | VERIFIED |
| Health endpoint | `/api/health` returned 200 during browser runs with explicit integration statuses | VERIFIED (local) |

## Blocked / not available

| Item | Reason | Status |
|------|--------|--------|
| Docker daemon | absent locally → no image build or compose smoke | BLOCKED |
| Redis server / phpredis | absent locally → config-level only | BLOCKED |
| ClamAV daemon | absent → fake-clamd protocol tests only | BLOCKED |
| SMTP | `MAIL_MAILER=log`, no authorized account | BLOCKED |
| TLS certificates | not provisioned | OWNER APPROVAL REQUIRED |
| DNS | `api.taisartownhub.com` NXDOMAIN (read-only resolution) | BLOCKED |
| Hosting/provider account | no access | OWNER APPROVAL REQUIRED |
| Backup off-site target | none authorized | BLOCKED |
| Monitoring/alert account | none | BLOCKED |
| Multi-replica | no Docker/shared infra → no two-instance test | NOT TESTED |

## Read-only domain observation (prior phase, current)

- `taisartownhub.com` and `www` resolve and serve HTTPS 200.
- `api.taisartownhub.com` has no DNS records → SPA API rewrite target unreachable.

## No fake success

Disabled/unavailable services are reported as such; no mocked test is presented as real infrastructure verification.
