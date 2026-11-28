# Phase 12 — Release Blockers & Risk Register (authoritative)

## Register

| ID | Blocker | Impact | Risk | Dependency | Approval | Prepared | Remaining action | Release without it? | Status |
|----|---------|--------|------|------------|----------|----------|------------------|---------------------|--------|
| BLK-01 | `api.taisartownhub.com` NXDOMAIN | SPA `/api/*` rewrites fail | BLOCKING | DNS/registrar | Owner | DNS report + read-only evidence | Create API DNS record | No | BLOCKING |
| BLK-02 | Backend host not provisioned | No API runtime | BLOCKING | Hosting provider + cost | Owner | Docker stack prepared | Choose/provision host | No | BLOCKING |
| BLK-03 | TLS certs absent | HTTPS API unavailable | BLOCKING | CA/provider | Owner | nginx TLS config | Install certs + renewal | No | BLOCKING |
| BLK-04 | Production DB not provisioned | No data layer | BLOCKING | DB host | Owner | 58 migrations locally verified; runbook | Provision + least-privilege user | No | BLOCKING |
| BLK-05 | Redis absent | Cache/session/queue fail in compose | BLOCKING | Redis service | Owner | compose config | Provision Redis | No | BLOCKING |
| BLK-06 | Persistent private storage absent | Vault data loss across instances | HIGH | Shared disk | Owner | named volumes configured | Provision shared disk | No | HIGH RISK |
| BLK-07 | Queue worker / scheduler not running | Jobs/tasks never execute | HIGH | Long-running processes | Owner | compose services | Operate workers | No | HIGH RISK |
| BLK-08 | ClamAV daemon absent | Uploads blocked (fail-closed) or unscanned | HIGH | ClamAV service | Owner | compose service + config | Provision daemon | No | HIGH RISK |
| BLK-09 | SMTP unconfigured | Email delivery not verified | MEDIUM | SMTP account | Owner | mail config | Provide SMTP or accept log transport | Maybe (documented) | MEDIUM RISK |
| BLK-10 | Google OAuth unconfigured | Sign-in disabled | MEDIUM | Google client | Owner | explicit 503 fallback | Provide client or keep disabled | Yes (disabled) | MEDIUM RISK |
| BLK-11 | Off-site backup target absent | No disaster recovery | HIGH | Storage + credentials | Owner | backup scripts + drill runbook | Provision encrypted target + drill | No | HIGH RISK |
| BLK-12 | Monitoring/alert account absent | Failures invisible | MEDIUM | Monitoring service | Owner | local health endpoint | Provision alerts | Maybe | MEDIUM RISK |
| BLK-13 | Production migrations not run | Schema missing | BLOCKING | Owner window | Owner | 10-step runbook | Authorize + execute | No | BLOCKING |
| BLK-14 | CI RED on base (3 checks failing) | Release gate not satisfied | BLOCKING | Fix/merge unmerged fixes | Owner decision | exact check-run evidence | Integrate fixes, rerun CI | No | BLOCKING |
| BLK-15 | 5 P1 security fixes unmerged | Known exploitable paths on main | BLOCKING | Merge decision | Owner | fixes on 3 branches | Integrate deliberately | No | BLOCKING |
| BLK-16 | Phase 7–11 docs absent on main | Evidence not integrated | MEDIUM | Merge decision | Owner | docs on branches | Integrate or reference | Maybe | MEDIUM RISK |
| BLK-17 | Penetration test not performed | Residual security risk unknown | MEDIUM | Security tester | Owner | automated checks only | Commission pentest | Maybe | MEDIUM RISK |
| BLK-18 | Payment gateways | N/A — cash/manual ledger by decision | LOW | None | Owner (decision recorded) | manual ledger works | none | Yes | RESOLVED (disabled) |

## Formal risk acceptances

**None.** No owner approval or signed risk disposition was provided in this review. Nothing above is FORMALLY ACCEPTED.
