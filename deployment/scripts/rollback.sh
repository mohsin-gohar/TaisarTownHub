#!/bin/bash
# TaisarTownHub Rollback Script
# Usage: sudo /usr/local/bin/taisartownhub-rollback.sh [backup_timestamp]
# Example: sudo /usr/local/bin/taisartownhub-rollback.sh 20261129_020000

set -euo pipefail

BACKUP_DIR="/var/backups/taisartownhub"
APP_DIR="/var/www/taisartownhub"

TIMESTAMP="${1:-}"
if [[ -z "${TIMESTAMP}" ]]; then
    echo "Available backups:"
    ls -1 ${BACKUP_DIR}/database/db_*.sql.gz | sed 's/.*db_\(.*\)\.sql\.gz/\1/' | sort -r
    echo ""
    echo "Usage: $0 <timestamp>"
    exit 1
fi

DB_FILE="${BACKUP_DIR}/database/db_${TIMESTAMP}.sql.gz"
ENV_FILE="${BACKUP_DIR}/config/env_${TIMESTAMP}.bak"
NGINX_FILE="${BACKUP_DIR}/config/nginx_${TIMESTAMP}.conf"
SUPERVISOR_FILE="${BACKUP_DIR}/config/supervisor_${TIMESTAMP}.conf"
STORAGE_FILE="${BACKUP_DIR}/files/storage_${TIMESTAMP}.tar.gz"

for f in "${DB_FILE}" "${ENV_FILE}" "${NGINX_FILE}" "${SUPERVISOR_FILE}"; do
    [[ -f "${f}" ]] || { echo "Missing backup file: ${f}"; exit 1; }
done

echo "Rolling back to ${TIMESTAMP}..."
echo "This will overwrite current database and config. Continue? (y/N)"
read -r confirm
[[ "${confirm}" == "y" ]] || exit 1

# Stop services
systemctl stop nginx php8.3-fpm supervisor
supervisorctl stop all

# Restore database
echo "Restoring database..."
gunzip -c "${DB_FILE}" | mysql -u taisartownhub -p"${DB_PASSWORD}" taisartownhub

# Restore config
cp "${ENV_FILE}" ${APP_DIR}/backend/.env
cp "${NGINX_FILE}" /etc/nginx/sites-available/taisartownhub.conf
cp "${SUPERVISOR_FILE}" /etc/supervisor/conf.d/taisartownhub.conf

# Restore storage if exists
if [[ -f "${STORAGE_FILE}" ]]; then
    echo "Restoring storage..."
    tar -xzf "${STORAGE_FILE}" -C ${APP_DIR}/backend/
fi

# Fix permissions
chown -R www-data:www-data ${APP_DIR}/backend/storage ${APP_DIR}/backend/bootstrap/cache
chmod -R 775 ${APP_DIR}/backend/storage ${APP_DIR}/backend/bootstrap/cache

# Restart services
systemctl start nginx php8.3-fpm
supervisorctl reread && supervisorctl update
supervisorctl start all

echo "Rollback complete. Run health checks:"
echo "  curl -I https://api.taisartownhub.com/health"
echo "  curl -I https://taisartownhub.com"