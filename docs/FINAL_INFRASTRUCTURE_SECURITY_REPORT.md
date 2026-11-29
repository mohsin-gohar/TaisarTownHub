# FINAL INFRASTRUCTURE SECURITY REPORT

## Status
**PARTIALLY_VERIFIED (config-level) / BLOCKED (runtime).**

## Branch / SHA
- Branch: `feat/agency-ui-repair-deploy`
- Baseline: `bf7f7c6345309af67bb679d9463960f54ea70b41`
- Final SHA: see final commit.

## Config-level findings
| Control | Status | Evidence |
|---|---|---|
| Docker Compose authoritative architecture | **PASS** | `docker-compose.yml` defines mysql/redis/clamav/migrate/backend/frontend/nginx/worker/scheduler; legacy native scripts guarded/deprecated |
| No public MySQL/Redis/ClamAV ports | **PASS** | compose exposes only nginx 80/443; redis/mysql/clamav have no host ports |
| Redis auth | **PASS** | `--requirepass`, `REDIS_PASSWORD` required; healthcheck uses `REDISCLI_AUTH` |
| ClamAV fail-closed config | **PASS** | compose sets `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`; backend config defaults to env-driven; scanner rejects unavailable/malformed replies |
| APP_KEY required | **PASS** | compose and entrypoint require `APP_KEY` |
| APP_DEBUG false | **PASS** | compose sets `APP_DEBUG=false`; preflight/deploy scripts reject `APP_DEBUG=true` |
| Migration controlled | **PASS** | separate one-shot `migrate` service; backend/worker/scheduler `RUN_MIGRATIONS=false` |
| TLS gateway headers | **PASS (config)** | nginx config includes HSTS, X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, COOP, CSP |
| Private storage not public | **PASS (config)** | nginx serves `/storage/` from public storage volume only; private vault not exposed |
| Secrets in .env permissions | **PASS (scripted)** | preflight/deploy warn/fail on missing/unsafe .env; `.env` chmod 600 documented |
| Legacy deployment script risk | **PASS (mitigated)** | `vps-deploy.sh` now exits unless `ALLOW_LEGACY_NATIVE_DEPLOY=I_UNDERSTAND`; header warns old branch/DNS/curl|bash pattern |

## Runtime checks (BLOCKED - no Docker/VPS)
- ClamAV healthy, freshclam signatures, INSTREAM clean/EICAR/unavailable: **BLOCKED**
- MySQL/Redis health in running stack: **BLOCKED**
- Worker/scheduler processing real jobs: **BLOCKED**
- Volume persistence across container recreation: **BLOCKED**
- HTTPS cert issuance/renewal on VPS: **BLOCKED**
- Firewall/Fail2Ban on VPS: **BLOCKED**
- Docker daemon not exposed publicly: **BLOCKED** (requires VPS audit)

## Security non-negotiables preserved
- No malware-scan disablement.
- No fail-closed disablement.
- No RBAC/tenant isolation weakening.
- No secrets committed.