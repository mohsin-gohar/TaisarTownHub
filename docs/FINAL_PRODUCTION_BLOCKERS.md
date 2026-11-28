# Final Production Blockers & Required Owner Approvals

Deployment is NOT authorized. No production action taken.

| ID | Blocker | Impact | Owner action | Release without it? |
|----|---------|--------|--------------|---------------------|
| B-01 | `api.` DNS NXDOMAIN | SPA API calls fail | Create API DNS record | No |
| B-02 | Backend host not provisioned | No API runtime | Select/provision Laravel-capable host | No |
| B-03 | TLS certificates absent | No HTTPS API | Provision certs + renewal | No |
| B-04 | Production DB not provisioned | No data layer | Provision MySQL + least-privilege user | No |
| B-05 | Redis absent (compose mode) | Cache/session/queue fail | Provision Redis or approve database-driver fallback | No |
| B-06 | ClamAV daemon absent | Uploads blocked (fail-closed) | Provision daemon; do not disable scanning | No |
| B-07 | Persistent shared storage absent | Vault data loss across replicas | Provision shared disk | No |
| B-08 | Queue worker / scheduler not running | Jobs/tasks never execute | Operate workers | No |
| B-09 | SMTP unconfigured | Email not delivered | Provide SMTP or accept log transport | Maybe |
| B-10 | Google OAuth unconfigured | Sign-in disabled | Provide client or keep disabled (503) | Yes (disabled) |
| B-11 | Off-site backup target absent | No disaster recovery | Provision encrypted target + restore drill | No |
| B-12 | Monitoring/alert account absent | Failures invisible | Provision alerts | Maybe |
| B-13 | Production migrations not run | Schema missing | Authorize migration window + backup | No |
| B-14 | CI red on base | Release gate not satisfied | Re-run CI on final branch | No |
| B-15 | Unmerged agent branches | Decisions pending | Decide integration/deletion policy | No |
| B-16 | Lighthouse/load test not re-run | Performance acceptance open | Staging measurement | Maybe |
| B-17 | Penetration test absent | Residual security risk unknown | Commission pentest | Maybe |
| B-18 | Payment gateways | N/A — cash ledger by decision | None | Yes (DISABLED) |

## Formal risk acceptances

**None recorded.** No owner approval or signed risk disposition was provided. Nothing is FORMALLY ACCEPTED.

## Preserved business decisions

- Manual/cash ledger retained; no payment gateway introduced or made mandatory.
- Malware fail-closed preserved; no security weakening for hosting.
- All prior reports preserved, including contradictory agent versions (merged, not deleted).
