# Phase 11.1 — Domain & DNS Readiness

Status: **PARTIALLY VERIFIED** (read-only observation; no changes made)

## Scope inspected

- `vercel.json` (rewrites/redirects), `nginx/nginx.conf` (server_name), `backend/.env.example`, `root .env.example`, `docs/PHASE_6_DNS_TLS_VERIFICATION.md`.

## Read-only DNS evidence (2026-11-29)

| Record queried | Observed value | Interpretation |
|----------------|----------------|----------------|
| `taisartownhub.com` A | `145.79.24.31`, `145.79.29.20` | Hostinger-assigned addresses (apex configured) |
| `taisartownhub.com` NS | `horizon.dns-parking.com`, `orbit.dns-parking.com` | Hostinger nameservers |
| `www.taisartownhub.com` CNAME | `www.taisartownhub.com.cdn.hstgr.net` → A `145.79.29.67`, `145.79.24.18` | Hostinger CDN; www configured |
| `taisartownhub.com` MX | `mx1.hostinger.com` (5), `mx2.hostinger.com` (10) | Hostinger mail |
| `taisartownhub.com` TXT | `v=spf1 include:_spf.mail.hostinger.com ~all` | SPF for Hostinger mail |
| `taisartownhub.com` AAAA | none | IPv6 not configured |
| `api.taisartownhub.com` | **no A/AAAA/CNAME (NXDOMAIN)** | API hostname not configured |

## Live HTTP evidence (read-only HEAD)

| URL | Result |
|-----|--------|
| `https://taisartownhub.com` | 200 |
| `https://www.taisartownhub.com` | 200 |
| `https://taisartownhub.vercel.app` | 200 |
| `https://api.taisartownhub.com/api/health` | DNS resolution failure |

## Findings

| Severity | Finding | Status |
|----------|---------|--------|
| P1 | `api.taisartownhub.com` does not resolve, but `vercel.json` rewrites `/api/:path*` to `https://api.taisartownhub.com/api/:path*` and nginx/CORS/Sanctum/OAuth redirect all assume this host. Live SPA API calls would fail. | BLOCKED — owner must provision backend host + DNS |
| — | Apex and www resolve and serve HTTP 200 | VERIFIED |
| — | Hostname mapping architecture: frontend apex/www (Hostinger/Vercel), backend `api.` subdomain, exact CORS/Sanctum origins in `backend/.env.example` | VERIFIED (config) |
| — | No invented DNS values in this report — only observed records | VERIFIED |

## Required owner actions (no values invented)

1. Decide backend host and its public IP/CNAME target.
2. Create `api` A/AAAA or CNAME record at registrar/Hostinger DNS.
3. Confirm Vercel domain attachment for apex/www and canonical redirect strategy (apex vs www).
4. Add provider verification TXT/CNAME records if required by chosen host.
5. Confirm DNS propagation, then re-run the exact read-only commands above.

## Non-actions

No registrar, DNS, or hosting settings changed. No records created/modified/deleted.
