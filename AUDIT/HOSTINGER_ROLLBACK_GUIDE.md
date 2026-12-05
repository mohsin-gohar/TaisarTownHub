# AUDIT — HOSTINGER ROLLBACK GUIDE

**Not executed. No production restore. No destructive DB. No force-push.** Owner authorization required. Preserve secrets; never print.

## Preconditions
Verified encrypted backup of DB + `storage` + `.env` + `bootstrap/cache`; tested restore in **separate scratch DB**; no live restore; rollback code tag; no schema reversal without evidence; no data deletion; no `migrate:fresh`/`db:wipe`/`DROP`/destructive SQL; no force-push. Keep `APP_KEY` same out-of-band; no regenerate.

## Code rollback
1. Re-point release symlink to previous verified release; `php artisan optimize:clear`; `php artisan queue:restart`; `php artisan schedule:work` check; no `git reset --hard`. `git revert` + normal safe push only if authorized; no force. Preserve current `.env`.
2. Restore `.env` backup only after comparing without printing; not read in agent. Preserve `APP_KEY`, `PAYMENTS_ENABLED=false`, `MALWARE_*=true`, `FILE_VAULT_ENCRYPTION=true`, `AGENCY_DOCUMENTS_DISK=documents`. No payment re-enable.
3. `php artisan config:cache && php artisan route:cache`; verify `/up`, `/api/health`, no exposed debug. 

## Database
Additive migrations; do not reverse-drop. If a migration must be reversed, owner + evidence + scratch test + backup; `php artisan migrate:rollback` only on authorized non-prod? Not automatic. Never restore over live; restore to scratch verify then separately authorized recovery. No `DROP`. Preserve `business_records`, `properties`, `transactions`, `transaction_payments`, `commissions`, `audit_logs`, `property_status_history`. No customer deletion.

## Storage
No permanent public R2 URLs; private. Don't delete bytes to rollback; reconciliation read-only; no orphan cleanup without auth. `documents`/`quarantine` retained. ClamAV scanner rollback doesn't mark unscanned clean. R2 rollback `AGENCY_DOCUMENTS_DISK=documents` only if private local verified; no fake. 

## Verify rollback
`/api/health`, tenant checks, property restored not public, payments disabled, upload fail-closed, no unscanned clean, no secret leakage, no `eventshub.site`. No production evidence claimed in repo.
