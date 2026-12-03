# Cloudflare R2 Setup Guide — TaisarTownHub

**Date:** 2026-12-03  
**Scope:** Manual Cloudflare/Hostinger setup instructions based on repository inspection. **No credentials invented. No production changes made. No R2 enabled.**

## Status legend

- **Completed** — implemented in repository.
- **Verified locally** — exercised in local/simulated tests; not production.
- **Verified on production** — confirmed on live Hostinger production with evidence.
- **Requires credentials** — needs secret/config values not available here.
- **Requires manual dashboard action** — needs Cloudflare/Hostinger/admin UI action.
- **Requires external service** — depends on Cloudflare R2/external service.
- **Blocked by hosting limitations** — current hosting cannot satisfy it as-is.

## 1. Repository R2 implementation (inspected)

| Item | Actual repo value/evidence | Status |
|---|---|---|
| Private R2 disk | `backend/config/filesystems.php` defines `disks.r2`: `driver=s3`, `key=env('R2_ACCESS_KEY_ID')`, `secret=env('R2_SECRET_ACCESS_KEY')`, `region=env('R2_REGION','auto')`, `bucket=env('R2_BUCKET')`, `endpoint=env('R2_ENDPOINT', env('R2_ACCOUNT_ID') ? 'https://'.env('R2_ACCOUNT_ID').'.r2.cloudflarestorage.com' : null)`, `url=env('R2_URL')`, `root=env('R2_ROOT','')`, `use_path_style_endpoint=env('R2_USE_PATH_STYLE_ENDPOINT',true)`, `visibility=private`, `throw=false`, `report=false`. | Completed |
| Disk selector | `filesystems.agency_documents_disk=env('AGENCY_DOCUMENTS_DISK','documents')`. `SecureFileStore::resolveDisk()` maps logical `documents` to configured disk; `quarantine` remains local/private. | Completed |
| R2 helper | `backend/app/Services/CloudflareR2Storage.php` — private object ops, no permanent public URL; `temporaryUrl()` is optional short-lived only. | Completed |
| Secure gateway | `backend/app/Services/SecureFileStore.php` handles encrypt/write/read/delete/move/scanStored/response; no bypass. | Completed |
| Smoke command | `backend/app/Console/Commands/R2SmokeTest.php` — `php artisan r2:smoke {--prefix=__tth_r2_smoke__}`. Requires `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, and `R2_ENDPOINT` or `R2_ACCOUNT_ID`. Writes harmless isolated object, verifies exists/read/checksum, generates short signed URL but does not print it, deletes and confirms removal. No secrets printed. | Completed |
| Package | `composer.json` requires `league/flysystem-aws-s3-v3:^3.35`; lock includes `league/flysystem-aws-s3-v3` 3.35.3 and `aws/aws-sdk-php`. | Completed; Verified locally |
| Local/simulated tests | `R2ObjectStoreTest`, `SecureFileStoreR2DiskTest`, quota/malware/vault feature tests on fake storage/isolated DB. | Verified locally |
| Real R2 connectivity | `php artisan r2:smoke` previously blocked: missing required private R2 configuration. No real bucket/token/account available. | **Requires credentials; Requires manual dashboard action; Requires external service** |
| Production R2 enabled | **Not enabled.** `AGENCY_DOCUMENTS_DISK` must remain `documents` until real verification passes. | Blocked |

## 2. Preconditions / safety rules

- Keep bucket **private**. No public bucket, no `r2.dev` public development URL, no public custom domain, no anonymous read/list/write.
- Do **not** set `R2_URL` to a public/permanent URL. Leave `R2_URL` empty unless a private controlled use is explicitly designed and approved.
- Do **not** put R2 keys in frontend, Git, screenshots, logs, or chat. Server-side `.env` only.
- Do **not** set `AGENCY_DOCUMENTS_DISK=r2` until `php artisan r2:smoke` passes on the target environment and private access is verified.
- Preserve `APP_KEY`, DB, MAIL, QUEUE, CACHE, MALWARE, FILE_VAULT, and all unrelated `.env` values.
- `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true` remain unchanged.

## 3. Manual Cloudflare setup

### 3.1 Create private R2 bucket

1. Sign in to Cloudflare dashboard. **Requires manual dashboard action**.
2. Go to **R2 Object Storage** > **Create bucket**. **Requires external service**.
3. Choose a clear private bucket name (e.g., production-only private bucket). Do not reuse dev/test for production.
4. Confirm bucket is **private** (no public access). Do not enable public bucket access/r2.dev/public domain.
5. Optional but recommended: enable object versioning/lifecycle only after understanding cost/retention impact; do not expose objects publicly.

### 3.2 Create bucket-scoped S3 API token

1. In Cloudflare R2, open **Manage R2 API Tokens** > **Create API token**. **Requires manual dashboard action**.
2. Permission: **Object Read & Write** for the selected bucket only. Do **not** grant Admin Read & Write, all-bucket access, or account-wide unnecessary permissions.
3. Scope token to **only the target bucket**. Create separate tokens for dev/staging/production.
4. After creation, copy the S3 **Access Key ID** and **Secret Access Key** once into secure server-side secret storage. **Requires credentials**. Never paste into chat/repo.
5. Record the Cloudflare **Account ID** from the R2/dashboard area.

### 3.3 Identify endpoint/account values

| Variable | Where to get it | Notes |
|---|---|---|
| `R2_ACCOUNT_ID` | Cloudflare account/R2 dashboard | Used to derive endpoint if `R2_ENDPOINT` not set. Keep private in server env. |
| `R2_ENDPOINT` | `https://<ACCOUNT_ID>.r2.cloudflarestorage.com` | Preferred explicit value. Repo uses `R2_ENDPOINT` first, else derives from `R2_ACCOUNT_ID`. |
| `R2_BUCKET` | R2 bucket name | Must match the private bucket. |
| `R2_ACCESS_KEY_ID` | R2 API token creation output | Server-side only. |
| `R2_SECRET_ACCESS_KEY` | R2 API token creation output | Server-side only; never print. |
| `R2_REGION` | Use `auto` | Repo default is `auto`. |
| `R2_USE_PATH_STYLE_ENDPOINT` | Use `true` | Repo default is `true`. |
| `R2_ROOT` | Optional prefix | Leave empty unless intentionally namespacing objects. |
| `R2_URL` | Optional | **Leave empty.** Do not set public/permanent URL. |
| `AGENCY_DOCUMENTS_DISK` | App config | Keep `documents` until real smoke/connectivity passes; then consider `r2`. |

## 4. Safe Hostinger env configuration (server-side only)

**Do not blindly overwrite `.env`. Backup `.env` first (`chmod 600`). Append/update only these R2 vars after review.** **Requires manual dashboard action; Requires credentials**.

```env
# Cloudflare R2 (server-side only; no frontend; no secrets in repo/chat)
R2_ACCOUNT_ID=<cloudflare-account-id>
R2_ACCESS_KEY_ID=<bucket-scoped-access-key-id>
R2_SECRET_ACCESS_KEY=<bucket-scoped-secret-access-key>
R2_BUCKET=<private-bucket-name>
R2_ENDPOINT=https://<cloudflare-account-id>.r2.cloudflarestorage.com
R2_REGION=auto
R2_ROOT=
R2_URL=
R2_USE_PATH_STYLE_ENDPOINT=true
AGENCY_DOCUMENTS_DISK=documents
```

After editing:

```bash
cd /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend
php artisan config:clear
php artisan config:cache
```

If deploying code that needs R2 package on production:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
```

## 5. Connectivity verification

### 5.1 Smoke test (required before enabling R2 disk)

```bash
php artisan r2:smoke
```

Expected pass signal: `R2 private smoke OK...` with checksum/size/signed-url-generated status; no secrets printed. Command writes only isolated `__tth_r2_smoke__` object and deletes it.

If missing config: command exits failure with `R2 smoke blocked: missing required private R2 configuration. No values printed.` or missing endpoint/account message.

### 5.2 Permission checks

- Token can write/read/delete only inside intended bucket. **Requires manual dashboard action**.
- Token cannot access other buckets. **Requires manual dashboard action**.
- Bucket has no public access. **Requires manual dashboard action**.
- No permanent public object URL exists. **Requires manual dashboard action**.

### 5.3 Enable R2 only after pass

Only after smoke test passes and private access is confirmed:

```env
AGENCY_DOCUMENTS_DISK=r2
```

Then:

```bash
php artisan config:clear
php artisan config:cache
php artisan queue:restart
```

Run controlled upload/download/rescan/quarantine/delete tests with authorized test accounts and no customer data. **Requires manual dashboard action; Requires credentials**.

## 6. What remains blocked

| Item | Status |
|---|---|
| Create Cloudflare account/bucket/token | Requires manual dashboard action; Requires external service |
| Obtain real R2 credentials | Requires credentials |
| Real `r2:smoke` pass | Requires credentials; Requires manual dashboard action |
| Enable `AGENCY_DOCUMENTS_DISK=r2` | Blocked until real smoke/connectivity pass |
| Real R2 upload/download/quarantine/rescan/delete/orphan verification | Requires credentials; Requires manual dashboard action |
| Production deployment of R2 config | Requires manual dashboard action; not authorized here |
