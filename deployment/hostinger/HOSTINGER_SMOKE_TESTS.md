# Hostinger Premium — Staging Smoke Tests

Run these **only on the staging domain** after deploying the packages. Nothing here has
been executed against Hostinger by the preparer; replace `<staging-domain>` and `<home>`
with the real values from hPanel.

## 1. Static frontend

```bash
BASE=https://<staging-domain>
curl -fsS "$BASE/" | grep -i "TaisarTownHub"
curl -fsS -o /dev/null -w "%{http_code}\n" "$BASE/properties"      # prerendered page = 200
curl -fsS -o /dev/null -w "%{http_code}\n" "$BASE/gallery"        # direct refresh = 200
curl -fsS -o /dev/null -w "%{http_code}\n" "$BASE/reset-password" # SPA fallback = 200
curl -fsS "$BASE/sitemap.xml" | head -5
curl -fsS "$BASE/robots.txt"
curl -fsS -o /dev/null -w "%{http_code}\n" "$BASE/.env"           # must be 403/404
```

Pass conditions: all 200; sitemap contains `https://taisartownhub.com` canonical URLs;
`.env` is denied; no `dist/` in URLs (assets load from `/assets/...`).

## 2. Laravel API

```bash
API=https://api.<staging-domain>
curl -fsS "$API/api/health"
curl -fsS -o /dev/null -w "%{http_code}\n" "$API/up"
```

Pass: `/api/health` returns JSON with `status: ok` and a DB connection check.

## 3. CORS preflight (from the frontend origin)

```bash
curl -s -D - -o /dev/null -X OPTIONS "$API/api/auth/login" \
  -H "Origin: https://taisartownhub.com" \
  -H "Access-Control-Request-Method: POST" \
  -H "Access-Control-Request-Headers: content-type,authorization,x-agency-id"
```

Pass: `Access-Control-Allow-Origin: https://taisartownhub.com`, no wildcard.

## 4. Auth, tenant isolation, private files

1. Register / log in through the staging UI with a test account.
2. Confirm a bearer token is returned and `/api/auth/me` works.
3. Try accessing another agency's document ID → must be 403/404, never another tenant's file.
4. Try a private document URL directly in the browser → must not bypass auth.
5. Confirm password-reset / verification links point to `https://taisartownhub.com`
   (FRONTEND_URL) — requires SMTP to actually deliver; otherwise verify generated URL in logs only.

## 5. Migrations / queues / scheduler (owner-approved only)

- `php artisan migrate:status` on the staging DB — all migrations applied.
- Queue a test saved-search alert; confirm the `jobs` row is processed by the cron worker.
- `php artisan schedule:list` shows the 4 registered tasks; cron `schedule:run` executes without error.

## 6. Uploads — expected FAILURE on Premium shared

- Attempt a document upload. With `MALWARE_SCAN_ENABLED=true` +
  `MALWARE_SCAN_FAIL_CLOSED=true` and no ClamAV daemon, the upload must be **rejected**.
- This is a known blocker (see `HOSTINGER_COMPATIBILITY_REPORT.md`), not a bug and not
  a reason to disable scanning.

## 7. Security assertions

```bash
curl -fsS -o /dev/null -w "%{http_code}\n" "$API/vendor/autoload.php"   # 404/403
curl -fsS -o /dev/null -w "%{http_code}\n" "$API/.env"                  # 404/403
curl -fsS -o /dev/null -w "%{http_code}\n" "$API/storage/app/private/documents" # 404/403
```

Pass: all blocked. Private Laravel app must live outside `public_html`.

Record results with date/time and actual HTTP codes. Do not mark a check passed unless
it was really executed.
