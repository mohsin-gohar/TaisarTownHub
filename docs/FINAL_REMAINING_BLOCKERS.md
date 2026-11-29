# FINAL REMAINING BLOCKERS

## Branch / baseline
- Branch: `feat/agency-ui-repair-deploy`
- Baseline for defect-closure pass: `e591fed968816ef7221f2a422158ba263740090c`
- Final SHA: see final delivery commit.

## Defect status
| Defect | Status | Notes |
|---|---|---|
| 1. First-install backup failure | **FIXED (repo-side)** | Deploy sequence reordered; backup required before migrations; backup.sh handles initial install metadata and integrity checks. Runtime first-install on VPS **NOT RUN**. |
| 2. TLS certificate bootstrap | **FIXED (repo-side)** | `tls-bootstrap.sh` added; preflight/deploy require certs; INSTALL.md documented. Real DNS/cert issuance **NOT RUN**. |
| 3. INSTALL env template reference | **FIXED** | `.env.example` referenced consistently. |
| 4. APP_KEY first-install procedure | **FIXED (repo-side)** | `generate-app-key.sh` added; ENVIRONMENT.md updated. Compose acceptance on real VPS **NOT RUN**. |
| 5. Smoke tests strict | **FIXED** | Critical checks fail deployment; no warning-only critical path. Runtime smoke on VPS **NOT RUN**. |
| 6. Backup dir outside git / cleanliness | **FIXED** | Default `/var/backups/taisartownhub`; .deploy/.backups ignored. Runtime permissions/retention on VPS **NOT RUN**. |
| 7. Production CORS cleanup | **FIXED** | Localhost origins removed from nginx CORS map. Runtime preflight/browser verification **NOT RUN**. |
| 8. Deployment safety | **FIXED (repo-side)** | Safety checks added. Real VPS behavior **NOT RUN**. |

## Remaining blockers (owner/VPS/runtime)
| ID | Status | Blocker | Owner action |
|---|---|---|---|
| B1 | **BLOCKED** | No VPS provisioned | Provision Ubuntu LTS VPS, SSH keys, firewall, Docker official install |
| B2 | **BLOCKED** | Docker runtime not available in this environment | Run docker compose config/build/up, health, smoke on VPS |
| B3 | **BLOCKED** | TLS real issuance/renewal not tested | Confirm DNS, run tls-bootstrap.sh, verify renewal hook |
| B4 | **BLOCKED** | ClamAV clean/EICAR/unavailable runtime proof | Run on VPS with real ClamAV; verify fail-closed |
| B5 | **BLOCKED** | Backup/restore drill on isolated env | Execute backup/restore, verify integrity and access controls |
| B6 | **BLOCKED** | First-install and redeploy runtime validation | Run deploy.sh on clean VPS and on existing install |
| B7 | **NOT RUN** | Full browser/network Playwright sweep | Run on staging after VPS deploy |

## Final decision
**NOT READY — BLOCKERS REMAIN**