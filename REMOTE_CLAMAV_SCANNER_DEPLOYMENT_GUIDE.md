# Remote Private ClamAV Scanner — Deployment Guide

**Date:** 2026-12-03  
**Important:** This guide is for a **separate private server**. **Do not deploy it to Hostinger shared hosting. Do not purchase anything without explicit owner authorisation.** The main website and MySQL remain on Hostinger.

## Status labels

**Implemented locally:** Laravel adapter + reference service files. **Requires purchase or separate infrastructure:** the scanner server itself. **Requires credentials:** TLS/token/signing secrets. **Requires manual setup:** every step below. **Blocked:** until a server is authorised and provisioned. **Verified against actual scanner:** none yet.

## 1. Architecture boundary

```
Hostinger shared: React + Laravel + MySQL (single source of truth)
        |  authenticated HTTPS (bytes + HMAC request signature)
        v
Separate private server: nginx/TLS -> tth-scanner -> ClamAV (real verdict)
        |
        +-- no website, no database, no permanent file retention
Cloudflare R2: private file bytes only (no scanning role)
```

## 2. Minimum practical resources (verifiable, not a purchase)

ClamAV must load/refresh signature databases; `clamd`/`clamscan` memory scales with signatures and concurrent scans. ClamAV documentation describes `clamd` as a long-running service with `clamd.conf`, and `clamscan` as loading the signature set per scan. Practical minimum for a small production agency workload:

| Resource | Minimum | Recommended |
|---|---|---|
| vCPU | 2 | 2–4 |
| RAM | 2 GB | **4 GB** (signature sets + concurrent scans headroom) |
| Disk | 20 GB NVMe | 40 GB (signatures, logs, OS) |
| Network | outbound HTTPS for freshclam; inbound 443 from Hostinger egress only | same |
| OS | Ubuntu/Debian LTS | same |

**Cost evidence (fetched 2026-12-03, provider pricing pages; verify live before any purchase):**
- Hetzner Cloud "Regular Performance" CPX12: 1 vCPU / 2 GB / 40 GB from **€9.99/month excl. VAT** (HEL1); CPX22: 2 vCPU / 4 GB / 80 GB from **€16.99/month excl. VAT** (HEL1). Source: `https://www.hetzner.com/cloud/regular-performance/`.
- Hetzner optional backups: from **€1.0980/month excl. VAT**; snapshots **€0.0143/GB/month**. Same source.
- These are **examples only**. No provider selected, no account created, no purchase made.

## 3. Server preparation (manual)

1. Provision a private VPS with the resources above. **Requires purchase or separate infrastructure.**
2. Install packages:
   ```sh
   apt-get update
   apt-get install -y clamav clamav-daemon python3 nginx certbot python3-certbot-nginx
   systemctl enable --now clamav-daemon clamav-freshclam
   freshclam   # verify signature update succeeds
   ```
3. Create an unprivileged service user and private temp directory:
   ```sh
   useradd --system --home /var/lib/tth-scanner --shell /usr/sbin/nologin tthscanner
   install -d -m 700 -o tthscanner -g tthscanner /var/lib/tth-scanner/tmp
   install -d -m 700 -o tthscanner -g tthscanner /etc/tth-scanner /opt/tth-scanner
   ```
4. Copy `scanner-service/app.py` to `/opt/tth-scanner/app.py` (owned by `tthscanner`, mode 600/700).
5. Generate **two distinct** secrets on the server; never paste them into chat, Git, or reports:
   ```sh
   openssl rand -hex 32   # -> TTH_SCAN_TOKEN
   openssl rand -hex 32   # -> TTH_SCAN_SIGNING_KEY
   ```
6. Create `/etc/tth-scanner/env` from `scanner-service/env.example` with real values, mode `600`.
7. Install `scanner-service/systemd.example.service` as `/etc/systemd/system/tth-scanner.service`, then:
   ```sh
   systemctl daemon-reload
   systemctl enable --now tth-scanner
   systemctl status tth-scanner
   ```

## 4. TLS + network (manual)

1. Use a private DNS name (e.g. `scanner.internal.example.com`) resolving to this server.
2. Obtain a TLS certificate (certbot example): `certbot --nginx -d scanner.internal.example.com`.
3. Adapt `scanner-service/nginx.example.conf`: correct certificate paths, `client_max_body_size 25m`, `proxy_read_timeout 40s`.
4. **Restrict inbound 443** at the provider firewall/security group to the Hostinger backend's egress IP(s) only. Do not allow 0.0.0.0/0.
5. The Python service binds `127.0.0.1:8080` only; never expose port 8080 publicly.
6. Keep `MALWARE_REMOTE_VERIFY_TLS=true` on the Laravel side. Never disable verification for production.

## 5. Hostinger-side configuration (manual, authorised only)

Append/update only these variables in the production `.env` (backup `.env` first, `chmod 600`; preserve `APP_KEY`, DB, mail, queue, cache, R2, vault):

```env
MALWARE_SCAN_ENABLED=true
MALWARE_SCAN_FAIL_CLOSED=true
MALWARE_SCANNER=remote
MALWARE_REMOTE_URL=https://<private-scanner-host>/scan
MALWARE_REMOTE_TOKEN=<server-side-token>
MALWARE_REMOTE_SIGNING_KEY=<server-side-signing-key>
MALWARE_REMOTE_TIMEOUT=30
MALWARE_REMOTE_RETRY=1
MALWARE_REMOTE_RETRY_DELAY_MS=200
MALWARE_REMOTE_MAX_BYTES=26214400
MALWARE_REMOTE_VERIFY_TLS=true
FILE_VAULT_ENCRYPTION=true
```

Then in the backend directory:

```sh
php artisan config:clear
php artisan config:cache
php artisan optimize
php artisan queue:restart
```

Verify `GET https://taisartownhub.com/api/health` reports `malware_scanning.driver=remote`, `status=enabled`, `fail_closed=true`.

## 6. Verification gates (captured evidence required)

| Test | Expected | Status |
|---|---|---|
| Harmless clean file via real upload route | `scan_status=scanned_clean`, authorized download works | Requires manual setup |
| EICAR file via real upload route | 422, quarantined, never clean/downloadable | Requires manual setup |
| Stop scanner, upload | 422 fail-closed, no approved metadata | Requires manual setup |
| Tamper signed verdict / wrong checksum / stale nonce | rejected as scan failure | Requires manual setup |
| Oversized upload | rejected before outbound request | Requires manual setup |
| Duplicate `(nonce, sha256)` | same verdict, no double scan | Requires manual setup |
| Freshclam status | signatures current; alert if stale | Requires manual setup |
| Logs | no token, signature, file content, or path | Requires manual setup |

## 7. Operations, backup, rollback

- Monitor service uptime, freshclam age, scan latency and failure counts. Alert on fail-closed rate spikes.
- Back up `/etc/tth-scanner/env` encrypted and offsite; protect it like `APP_KEY`. Rotate tokens by updating both sides together.
- **No file retention:** the service deletes each temp copy in `finally`; verify no files accumulate in `TTH_PRIVATE_TMP`.
- Rollback: remove `MALWARE_SCANNER=remote` / restore the previous config and rebuild cache. With `MALWARE_SCAN_FAIL_CLOSED=true` and no reachable scanner, uploads will be rejected — this is correct fail-closed behaviour, not a reason to set fail-closed false.
- Never set `MALWARE_SCAN_ENABLED=false` or `MALWARE_SCAN_FAIL_CLOSED=false` to work around an outage.

## 8. Status

**Blocked** until a separate server is authorised and provisioned. The Laravel adapter and reference service are implemented locally; no real scanner verification, no purchase, no Hostinger production change.
