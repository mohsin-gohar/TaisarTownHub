# Rollback Instructions — Hostinger Premium staging/production

No rollback action has been performed by the preparer. Execute manually only if needed.

## A. Before any deployment (mandatory backup)

1. **File Manager:** compress the current `public_html/` (and the existing Node Web App
   files) into a dated zip and download it locally.
2. **Databases:** hPanel → phpMyAdmin → Export → download `.sql.gz`.
3. Keep the previous release's ZIPs (`frontend-upload.zip`, `backend-app.zip`) — the
   reproducible script overwrites them, so copy them to an archive folder first.

## B. Roll back the frontend (static React)

1. Delete the newly extracted contents of `public_html/` (keep `api/` if the API is
   still serving correctly).
2. Extract the previously saved `public_html` backup zip back into `public_html/`.
3. Re-check `GET /` and one direct route (`/properties`) in a browser.

## C. Roll back the API

1. Move the newly deployed `<home>/taisartownhub-backend/` aside (rename to
   `...-failed-<date>`).
2. Restore the previous backend directory from backup to
   `<home>/taisartownhub-backend/`.
3. Restore its `.env` from the **encrypted backup** (the new `.env` contains new secrets —
   do not reuse it if rolling back).
4. Clear caches: `php artisan config:clear && php artisan route:cache`.
5. If `api/` document-root files were changed, restore `backend-public.zip` from the
   previous release and re-apply its `$appBase` path.

## D. Database rollback

- **Never** rely on `php artisan migrate:rollback` for destructive `down()` methods.
- Restore the pre-deployment SQL dump via phpMyAdmin into the same database.
- Take a fresh dump *before* restoring the old one, so you can return to the attempted state.

## E. Domain / Web App rollback

- The existing Node.js Web App was **not deleted or modified** by the preparation.
- If the main domain was reassigned during go-live and must be reverted, use hPanel
  Domains settings to point it back to the Web App manually.
- Do not delete anything in hPanel to "fix" a failed staging deploy; restore files instead.

## F. APP_KEY warning

Do **not** casually regenerate `APP_KEY` on a live system: encrypted vault files and
sessions become unreadable. If a key rotation is required, use
`APP_PREVIOUS_KEYS` and `php artisan vault:encrypt` with a verified backup.
