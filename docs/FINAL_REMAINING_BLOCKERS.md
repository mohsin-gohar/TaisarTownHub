# FINAL REMAINING BLOCKERS

## Branch / baseline
- Branch: `feat/agency-ui-repair-deploy`
- Starting HEAD for this closure pass: `f75af6141f2c17b57ab48b21d7d6bff540cc7b95`
- Final SHA: see the final commit on the branch / delivery message.
- `main` untouched.

## Repo-side defects — closed
| Defect | Status |
|---|---|
| TLS dry-run did not restore nginx | **FIXED / tested** |
| `NGINX_STOPPED_BY_US` cleared before full recovery | **FIXED / tested** |
| Post-symlink `sync` failure not rollback-recoverable | **FIXED / tested** |
| Versioned cert release + one atomic `current` switch | **VERIFIED / tested** |
| Backup weak permissions / missing checksums | **FIXED** |
| Smoke tests accepted degraded API or merely running services | **FIXED** |
| Preflight weak env/TLS/production checks | **FIXED** |
| Restore validation/safe failure handling | **FIXED** |
| Entrypoint hid `storage:link` failure | **FIXED** |
| Worker missing explicit `APP_DEBUG=false` | **FIXED** |
| Docker CI stale TLS layout / stale origin assertions | **FIXED** |

## Verification
- Backend: **516 passed, 5625 assertions, 0 failed**.
- Frontend: **165/165 tests**, lint + build + prerender + bundle **PASS**.
- TLS failure-injection: **128 pass, 0 fail, 3 skipped** (131 checks).
- Bash/POSIX syntax, Composer validate/audit, `git diff --check`: **PASS**.
- ShellCheck: **NOT RUN** (not installed).
- Docker Compose config/build/runtime: **BLOCKED** (Docker unavailable locally).

## Remaining blockers (owner/VPS/runtime)
| ID | Status | Blocker | Owner action |
|---|---|---|---|
| B1 | **BLOCKED** | No VPS provisioned | Provision Ubuntu LTS VPS, SSH keys, firewall, Docker official install |
| B2 | **BLOCKED** | Docker runtime unavailable here | Run compose config/build/up, health and smoke on VPS |
| B3 | **BLOCKED** | Real TLS issuance/renewal/recovery not proven | Confirm DNS, run bootstrap, install systemd timer, test dry-run/failure recovery |
| B4 | **BLOCKED** | ClamAV/Redis/queue/scheduler runtime proof | Run smoke + EICAR + authenticated Redis + worker/scheduler checks on VPS |
| B5 | **BLOCKED** | Backup/restore drill not run on isolated env | Execute verified backup/restore and record evidence |
| B6 | **BLOCKED** | First-install and redeploy not run | Run `deploy.sh` on clean VPS and existing install |
| B7 | **NOT RUN** | Full browser/network Playwright sweep | Run on staging after VPS deploy |

## Final decision
**SOURCE AUDIT COMPLETE / REPOSITORY DEPLOYMENT READY. VPS RUNTIME NOT VERIFIED. PRODUCTION DEPLOYMENT NOT APPROVED.**
