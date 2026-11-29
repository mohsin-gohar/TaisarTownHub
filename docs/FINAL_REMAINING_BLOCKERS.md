# Final Remaining Blockers

All items below are **external / owner-controlled** — no application-code defect remains open.

| ID | Blocker | Impact | Owner action | Can release without it? | Status |
|----|---------|--------|--------------|--------------------------|--------|
| B-01 | Hostinger VPS not provisioned | No host for Docker stack | Provision Ubuntu 22.04/24.04 VPS with Docker | No | BLOCKED |
| B-02 | Domain DNS (`api.taisartownhub.com` NXDOMAIN observed) | SPA `/api/*` rewrite target unreachable | Create A/CNAME for API host; confirm apex/www | No | BLOCKED |
| B-03 | TLS certificates absent | No HTTPS API/frontend | Provision certs (Let's Encrypt on VPS) + renewal | No | BLOCKED |
| B-04 | Production secrets not supplied | App cannot boot in production | Provide APP_KEY, DB_PASSWORD, REDIS_PASSWORD via secret manager / VPS env | No | BLOCKED |
| B-05 | Production MySQL not provisioned | No data layer | Create DB + least-privilege user on VPS | No | BLOCKED |
| B-06 | Redis not provisioned | Compose cache/session/queue fail | Run Redis service (compose already defines it) | No | BLOCKED |
| B-07 | ClamAV daemon/signatures not provisioned | Uploads blocked (fail-closed) | Run ClamAV service + signature updates | No | BLOCKED |
| B-08 | Persistent storage backup target absent | No disaster recovery | Configure encrypted off-site target + restore drill | No | HIGH RISK |
| B-09 | SMTP credentials absent | Email not delivered | Provide SMTP account or explicitly keep log transport | Maybe | MEDIUM RISK |
| B-10 | Google OAuth credentials absent | Sign-in disabled (explicit 503) | Provide OAuth client or keep disabled | Yes (disabled) | MEDIUM RISK |
| B-11 | Monitoring/alert account absent | Failures invisible locally | Provision external monitoring | Maybe | MEDIUM RISK |
| B-12 | Production migration window not authorized | Schema not applied | Owner approval + backup before `migrate` | No | OWNER APPROVAL REQUIRED |
| B-13 | Deployment not authorized | No go-live | Explicit owner go-live approval | No | OWNER APPROVAL REQUIRED |
| B-14 | Docker image build smoke not run locally | No local container evidence | Run on VPS (Docker daemon absent here) | No | NOT TESTED (local) |
| B-15 | Lighthouse / load test not re-run | Performance acceptance open | Stage + measure | Maybe | NOT TESTED |
| B-16 | Real backup restore drill not run | Recovery unverified | Run `scripts/restore-drill.ps1` on disposable target | No | NOT TESTED |
| B-17 | Payment gateways | N/A — cash/manual ledger by business decision | None | Yes | DISABLED |
| B-18 | Penetration test not performed | Residual risk unknown | Commission external pentest | Maybe | MEDIUM RISK |

## Formal risk acceptances

**None recorded.** No owner approval or signed risk disposition has been provided. Nothing is FORMALLY ACCEPTED.
