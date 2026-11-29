# FINAL REMAINING BLOCKERS

## Branch / SHA
- Branch: `feat/agency-ui-repair-deploy`
- Baseline: `bf7f7c6345309af67bb679d9463960f54ea70b41`
- Final SHA: see final commit.

## Blockers
| ID | Status | Blocker | Why blocked | Owner action |
|---|---|---|---|---|
| B1 | **BLOCKED** | No Hostinger VPS provisioned | Environment has no VPS; agent must not purchase/upgrade | Provision Ubuntu LTS VPS, SSH keys, firewall, Docker official install |
| B2 | **BLOCKED** | Docker runtime validation not executed | Docker/Compose not installed in current environment | Run `docker compose config`, build, up, health checks on VPS/staging machine |
| B3 | **BLOCKED** | ClamAV real runtime proof (clean/EICAR/unavailable, fail-closed) | Requires running ClamAV service | Run smoke tests on Docker stack; verify EICAR rejected, clean file accepted, daemon-down rejects uploads |
| B4 | **BLOCKED** | Backup/restore drill | Requires running Docker volumes/DB | Execute backup.sh and restore.sh on isolated environment; verify integrity |
| B5 | **BLOCKED** | TLS/DNS/cutover | Owner authorization + VPS IP + domain control required | Configure certs, DNS A records, authorized cutover only |
| B6 | **NOT RUN** | Full Playwright required-page/interaction sweep | Time/scope; smoke only executed | Run full spec covering all required pages/forms/refresh/console/network on staging |
| B7 | **NOT RUN** | Full browser network-zero audit for demo-blocked writes | Smoke only | Automate network assertions in Playwright |
| B8 | **NOT RUN** | Load testing/VPS sizing | No VPS | Run load tests on staging; size VPS based on observed usage |

## Final decision
**NOT READY — BLOCKERS REMAIN**