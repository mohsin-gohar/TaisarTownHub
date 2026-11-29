#!/bin/bash
# LEGACY / DEPRECATED — native host install rollback. Not authoritative.
# Authoritative production: Docker Compose via deployment/hostinger-vps/rollback.sh
# TaisarTownHub Rollback Script
# Usage: sudo /usr/local/bin/taisartownhub-rollback.sh [backup_timestamp] [--dry-run]
# Example: sudo /usr/local/bin/taisartownhub-rollback.sh 20261129_020000
# Example: sudo /usr/local/bin/taisartownhub-rollback.sh 20261129_020000 --dry-run

set -euo pipefail

BACKUP_DIR="/var/backups/taisartownhub"
APP_DIR="/var/www/taisartownhub"
CREDENTIALS_FILE="/root/.mysql_credentials"

DRY_RUN=false
TIMESTAMP=""

# Parse arguments
for arg in "$@"; do
    case $arg in
        --dry-run)
            DRY_RUN=true
            ;;
        *)
            if [[ -z "${TIMESTAMP}" ]]; then
                TIMESTAMP="${arg}"
            fi
            ;;
    esac
done

if [[ -z "${TIMESTAMP}" ]]; then
    echo "Available backups:"
    ls -1 ${BACKUP_DIR}/database/db_*.sql.gz 2>/dev/null | sed 's/.*db_\(.*\)\.sql\.gz/\1/' | sort -r || echo "  (none found)"
    echo ""
    echo "Usage: $0 <timestamp> [--dry-run]"
    echo "  --dry-run    Show what would be done without executing"
    exit 1
fi

# Load credentials
if [[ -f "${CREDENTIALS_FILE}" ]]; then
    source "${CREDENTIALS_FILE}"
fi

DB_FILE="${BACKUP_DIR}/database/db_${TIMESTAMP}.sql.gz"
ENV_FILE="${BACKUP_DIR}/config/env_${TIMESTAMP}.bak"
NGINX_FILE="${BACKUP_DIR}/config/nginx_${TIMESTAMP}.conf"
SUPERVISOR_FILE="${BACKUP_DIR}/config/supervisor_${TIMESTAMP}.conf"
STORAGE_FILE="${BACKUP_DIR}/files/storage_${TIMESTAMP}.tar.gz"

for f in "${DB_FILE}" "${ENV_FILE}" "${NGINX_FILE}" "${SUPERVISOR_FILE}"; do
    [[ -f "${f}" ]] || { echo "Missing backup file: ${f}"; exit 1; }
done

echo "=========================================="
echo "Rollback to ${TIMESTAMP}"
echo "=========================================="
echo "Database: ${DB_FILE}"
echo "Env config: ${ENV_FILE}"
echo "Nginx config: ${NGINX_FILE}"
echo "Supervisor config: ${SUPERVISOR_FILE}"
[[ -f "${STORAGE_FILE}" ]] && echo "Storage: ${STORAGE_FILE}" || echo "Storage: (not available)"
echo "Dry-run: ${DRY_RUN}"
echo "=========================================="

if [[ "${DRY_RUN}" == "true" ]]; then
    echo "DRY RUN - No changes will be made."
    echo ""
    echo "Would perform:"
    echo "  1. Backup current database to ${BACKUP_DIR}/database/db_pre_rollback_$(date +%Y%m%d_%H%M%S).sql.gz"
    echo "  2. Restore database from ${DB_FILE}"
    echo "  3. Restore .env from ${ENV_FILE}"
    echo "  4. Restore nginx config from ${NGINX_FILE}"
    echo "  5. Restore supervisor config from ${SUPERVISOR_FILE}"
    [[ -f "${STORAGE_FILE}" ]] && echo "  6. Restore storage from ${STORAGE_FILE}"
    echo "  7. Reload services (nginx, php-fpm, supervisor)"
    exit 0
fi

echo "This will:"
echo "  1. Backup current database"
echo "  2. Overwrite database with backup from ${TIMESTAMP}"
echo "  3. Restore .env, nginx, and supervisor configs"
[[ -f "${STORAGE_FILE}" ]] && echo "  4. Restore storage files"
echo ""
echo "Continue? (y/N)"
read -r confirm
[[ "${confirm}" == "y" ]] || { echo "Aborted."; exit 1; }

# Backup current state before rollback
log "Backing up current database before rollback..."
mkdir -p ${BACKUP_DIR}/database
mysqldump --single-transaction --routines --triggers -u taisartownhub -p"${DB_PASSWORD}" taisartownhub | gzip > ${BACKUP_DIR}/database/db_pre_rollback_$(date +%Y%m%d_%H%M%S).sql.gz

# Backup current configs
cp ${APP_DIR}/backend/.env ${BACKUP_DIR}/config/env_pre_rollback_$(date +%Y%m%d_%H%M%S).bak
cp /etc/nginx/sites-available/taisartownhub.conf ${BACKUP_DIR}/config/nginx_pre_rollback_$(date +%Y%m%d_%H%M%S).conf
cp /etc/supervisor/conf.d/taisartownhub.conf ${BACKUP_DIR}/config/supervisor_pre_rollback_$(date +%Y%m%d_%H%M%S).conf

# Graceful service reload instead of hard stop
log "Reloading services gracefully..."

# Restore database
log "Restoring database..."
gunzip -c "${DB_FILE}" | mysql -u taisartownhub -p"${DB_PASSWORD}" taisartownhub

# Restore config
log "Restoring configurations..."
cp "${ENV_FILE}" ${APP_DIR}/backend/.env
cp "${NGINX_FILE}" /etc/nginx/sites-available/taisartownhub.conf
cp "${SUPERVISOR_FILE}" /etc/supervisor/conf.d/taisartownhub.conf

# Restore storage if exists
if [[ -f "${STORAGE_FILE}" ]]; then
    log "Restoring storage..."
    tar -xzf "${STORAGE_FILE}" -C ${APP_DIR}/backend/
fi

# Fix permissions
chown -R www-data:www-data ${APP_DIR}/backend/storage ${APP_DIR}/backend/bootstrap/cache
chmod -R 775 ${APP_DIR}/backend/storage ${APP_DIR}/backend/bootstrap/cache

# Reload services
log "Reloading services..."
nginx -t && systemctl reload nginx
systemctl reload php8.3-fpm
supervisorctl reread && supervisorctl update
supervisorctl restart all

log "Rollback complete. Run health checks:"
echo "  curl -I https://api.taisartownhub.com/health"
echo "  curl -I https://taisartownhub.com"
echo ""
echo "Pre-rollback backups saved with 'pre_rollback' prefix."