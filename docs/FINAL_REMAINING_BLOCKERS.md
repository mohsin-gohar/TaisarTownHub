# FINAL REMAINING BLOCKERS

## Branch / baseline
- Branch: `feat/agency-ui-repair-deploy`
- Baseline for defect-closure pass: `e591fed968816ef7221f2a422158ba263740090c`
- Final SHA: see final delivery commit.

## Defect status
| Defect | Status | Notes |
|---|---|---|
| 1. First-install backup failure | **FIXED (repo-side)** | Backup required before migrations; initial-install metadata/integrity checks. Runtime first-install on VPS **NOT RUN**. |
| 2. TLS certificate bootstrap | **FIXED (repo-side)** | `tls-bootstrap.sh` records state, trap restore, validation, atomic install. Real DNS/cert issuance **NOT RUN**. |
| 3. INSTALL env template reference | **FIXED** | `.env.example` referenced consistently. |
| 4. APP_KEY first-install procedure | **FIXED (repo-side)** | `generate-app-key.sh` secure, no overwrite, no print. Runtime **NOT RUN**. |
| 5. Smoke tests strict | **FIXED** | Critical checks fail. Runtime **NOT RUN**. |
| 6. Backup dir outside git / cleanliness | **FIXED** | Default `/var/backups/taisartownhub`, 700, retention explicit. Runtime **NOT RUN**. |
| 7. Production CORS cleanup | **FIXED** | Localhost origins removed. Runtime **NOT RUN**. |
| 8. Deployment safety | **FIXED (repo-side)** | Safety checks added. Runtime **NOT RUN**. |
| 9. TLS renewal & recovery lifecycle | **FIXED (repo-side)** | `tls-renew.sh`/`tls-lib.sh`/systemd timer added; stop/restore trap, validation, atomic install, no migration/deploy trigger. **Live cert renewal NOT tested.** |

## Remaining blockers (owner/VPS/runtime)
| ID | Status | Blocker | Owner action |
|---|---|---|---|
| B1 | **BLOCKED** | No VPS provisioned | Provision Ubuntu LTS VPS, SSH keys, firewall, Docker official install |
| B2 | **BLOCKED** | Docker runtime not available in this environment | Run docker compose config/build/up, health, smoke on VPS |
| B3 | **BLOCKED** | TLS real issuance/renewal/recovery not tested on VPS | Confirm DNS, run tls-bootstrap.sh, install systemd timer, test renew/dry-run/failure recovery on VPS |
| B4 | **BLOCKED** | ClamAV clean/EICAR/unavailable runtime proof | Run on VPS with real ClamAV; verify fail-closed |
| B5 | **BLOCKED** | Backup/restore drill on isolated env | Execute backup/restore, verify integrity and access controls |
| B6 | **BLOCKED** | First-install and redeploy runtime validation | Run deploy.sh on clean VPS and on existing install |
| B7 | **NOT RUN** | Full browser/network Playwright sweep | Run on staging after VPS deploy |

## Final decision
**NOT READY — BLOCKERS REMAIN**