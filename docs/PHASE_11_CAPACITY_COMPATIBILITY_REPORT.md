# Phase 11.11 — Infrastructure Compatibility & Capacity Report

Status: **PARTIALLY VERIFIED** (config/limits inspected; no capacity test performed)

## Actual configured limits

| Dimension | Evidence | Value / note |
|-----------|----------|--------------|
| PHP runtime | `docker/php-prod.ini`, Dockerfile.prod | PHP 8.3-FPM, opcache; upload limits raised for 25MB docs + 10MB maps |
| Nginx body size | `nginx/nginx.conf` | `client_max_body_size 50m` |
| Nginx connections | `nginx/nginx.conf` | `worker_connections 2048` |
| Rate limits | nginx + Laravel | login 5r/m, register 3r/m, general 60r/m |
| DB connections | compose services | mysql 8.4; backend replicas + worker + scheduler + migrate share one DB; no explicit max-connections tuning in repo |
| Workers | docker-compose.yml | 1 `queue:work --tries=3 --timeout=90`; `restart: unless-stopped` |
| Scheduler | docker-compose.yml | 1 `schedule:work`; 4 tasks; overlap protection on 2 |
| Persistent storage | named volumes | `private_vault`, `public_storage`, `mysql_data`, `redis_data`, `clamav_data` |
| Multi-instance | nginx resolver + shared volumes | backend horizontally scalable; no instance-local business data |
| Sleep/hibernation | compose services `restart: unless-stopped` | Requires always-on host; sleeping free tiers unsuitable |

## Environment distinctions

| Environment | Suitability | Evidence |
|-------------|-------------|----------|
| Development | Local XAMPP/MySQL, PHP 8.2.12 | VERIFIED (this session) |
| Demo | Shared hosting/InfinityFree with `QUEUE=sync`, malware off — security reduced | DOCUMENTED (Phase 6 docs) |
| Staging | Docker Compose on a capable machine with test secrets | PREPARED, BLOCKED on host |
| Production | Same Compose stack with owner-supplied DNS/TLS/secrets/backups/monitoring | PREPARED, BLOCKED on owner |

## Findings

| Severity | Finding | Status |
|----------|---------|--------|
| P1 | Free sleeping/ephemeral hosting cannot satisfy private vault persistence, ClamAV, workers, scheduler — not production-ready for private business data. | DOCUMENTED |
| — | No real capacity/load measurement performed (CPU/RAM/concurrency) | NOT TESTED |
| — | `nginx -t` and `docker compose config` unavailable (no binaries) | NOT TESTED |

## Owner inputs needed

CPU/RAM/disk of target host, expected concurrent users, upload volume, DB connection ceiling, worker count, and whether the host sleeps. No provider/capacity claim is made without these.
