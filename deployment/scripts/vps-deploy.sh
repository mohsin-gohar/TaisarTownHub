#!/bin/bash
# TaisarTownHub VPS Provisioning & Deployment Script
# Run as root on fresh Ubuntu 24.04 LTS VPS
# Usage: curl -fsSL https://raw.githubusercontent.com/mohsin-gohar/TaisarTownHub/main/deployment/scripts/vps-deploy.sh | sudo bash

set -euo pipefail

# =============================================================================
# CONFIGURATION
# =============================================================================
REPO_URL="https://github.com/mohsin-gohar/TaisarTownHub.git"
DEPLOY_BRANCH="deploy/production-20261129"
APP_DIR="/var/www/taisartownhub"
DOMAIN_MAIN="taisartownhub.com"
DOMAIN_API="api.taisartownhub.com"
EMAIL="admin@taisartownhub.com"  # For Let's Encrypt notifications
MYSQL_ROOT_PASSWORD="$(openssl rand -base64 32)"
DB_NAME="taisartownhub"
DB_USER="taisartownhub"
DB_PASSWORD="$(openssl rand -base64 32)"
REDIS_PASSWORD="$(openssl rand -base64 32)"
APP_KEY="base64:$(openssl rand -base64 32)"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log() { echo -e "${GREEN}[$(date +'%Y-%m-%d %H:%M:%S')] $*${NC}"; }
warn() { echo -e "${YELLOW}[$(date +'%Y-%m-%d %H:%M:%S')] WARNING: $*${NC}"; }
error() { echo -e "${RED}[$(date +'%Y-%m-%d %H:%M:%S')] ERROR: $*${NC}"; exit 1; }

# =============================================================================
# PRE-FLIGHT CHECKS
# =============================================================================
[[ $EUID -eq 0 ]] || error "Must run as root"

log "Starting TaisarTownHub VPS provisioning..."

# =============================================================================
# SYSTEM UPDATE & BASE PACKAGES
# =============================================================================
log "Updating system packages..."
apt-get update && apt-get upgrade -y

log "Installing base packages..."
apt-get install -y \
    curl wget gnupg2 ca-certificates lsb-release \
    software-properties-common apt-transport-https \
    git unzip htop vim ncdu iotop \
    ufw fail2ban logrotate \
    certbot python3-certbot-nginx

# =============================================================================
# PHP 8.3 + EXTENSIONS
# =============================================================================
log "Adding PHP repository..."
add-apt-repository -y ppa:ondrej/php
apt-get update

log "Installing PHP 8.3 and extensions..."
apt-get install -y \
    php8.3-fpm php8.3-cli php8.3-common \
    php8.3-mysql php8.3-pgsql php8.3-sqlite3 \
    php8.3-redis php8.3-memcached \
    php8.3-gd php8.3-imagick \
    php8.3-curl php8.3-mbstring php8.3-xml php8.3-zip \
    php8.3-bcmath php8.3-intl php8.3-soap \
    php8.3-readline php8.3-pcov php8.3-xdebug

# =============================================================================
# COMPOSER
# =============================================================================
log "Installing Composer..."
curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# =============================================================================
# NODE.JS 22 (LTS) + PNPM
# =============================================================================
log "Installing Node.js 22..."
curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
apt-get install -y nodejs
npm install -g pnpm

# =============================================================================
# MYSQL 8.0
# =============================================================================
log "Installing MySQL 8.0..."
DEBIAN_FRONTEND=noninteractive apt-get install -y mysql-server

log "Securing MySQL..."
mysql -e "ALTER USER 'root'@'localhost' IDENTIFIED WITH mysql_native_password BY '${MYSQL_ROOT_PASSWORD}';"
mysql -e "DELETE FROM mysql.user WHERE User='';"
mysql -e "DELETE FROM mysql.user WHERE User='root' AND Host NOT IN ('localhost', '127.0.0.1', '::1');"
mysql -e "DROP DATABASE IF EXISTS test;"
mysql -e "DELETE FROM mysql.db WHERE Db='test' OR Db='test\\_%';"
mysql -e "FLUSH PRIVILEGES;"

log "Creating application database..."
mysql -u root -p"${MYSQL_ROOT_PASSWORD}" -e "
    CREATE DATABASE ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
    GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost';
    FLUSH PRIVILEGES;
"

# Save credentials
cat > /root/.mysql_credentials <<EOF
MYSQL_ROOT_PASSWORD=${MYSQL_ROOT_PASSWORD}
DB_NAME=${DB_NAME}
DB_USER=${DB_USER}
DB_PASSWORD=${DB_PASSWORD}
EOF
chmod 600 /root/.mysql_credentials

# =============================================================================
# REDIS
# =============================================================================
log "Installing Redis..."
apt-get install -y redis-server

log "Configuring Redis..."
sed -i 's/^# requirepass .*/requirepass '"${REDIS_PASSWORD}"'/' /etc/redis/redis.conf
sed -i 's/^bind 127.0.0.1 -::1/bind 127.0.0.1/' /etc/redis/redis.conf
systemctl restart redis-server

# Save Redis password
echo "REDIS_PASSWORD=${REDIS_PASSWORD}" >> /root/.mysql_credentials

# =============================================================================
# CLAMAV
# =============================================================================
log "Installing ClamAV..."
apt-get install -y clamav clamav-daemon clamav-freshclam

log "Updating virus definitions..."
freshclam

log "Starting ClamAV daemon..."
systemctl enable --now clamav-daemon clamav-freshclam

# =============================================================================
# NGINX
# =============================================================================
log "Installing Nginx..."
apt-get install -y nginx

# Copy nginx config
cp /var/www/taisarTownHub/deployment/nginx/taisartownhub.conf /etc/nginx/sites-available/
ln -sf /etc/nginx/sites-available/taisartownhub.conf /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default

# Test and reload
nginx -t && systemctl reload nginx

# =============================================================================
# PHP-FPM POOL
# =============================================================================
log "Configuring PHP-FPM pool..."
cp /var/www/taisarTownHub/deployment/scripts/php-fpm-taisartownhub.conf /etc/php/8.3/fpm/pool.d/taisartownhub.conf
mkdir -p /var/log/php8.3-fpm
chown www-data:www-data /var/log/php8.3-fpm
systemctl reload php8.3-fpm

# =============================================================================
# SUPERVISOR
# =============================================================================
log "Installing Supervisor..."
apt-get install -y supervisor

cp /var/www/taisarTownHub/deployment/supervisor/taisartownhub.conf /etc/supervisor/conf.d/
mkdir -p /var/log/supervisor
chown www-data:www-data /var/log/supervisor
supervisorctl reread && supervisorctl update

# =============================================================================
# DEPLOY APPLICATION
# =============================================================================
log "Cloning repository..."
mkdir -p ${APP_DIR}
cd ${APP_DIR}
git clone -b ${DEPLOY_BRANCH} ${REPO_URL} .

log "Setting permissions..."
chown -R www-data:www-data ${APP_DIR}
chmod -R 755 ${APP_DIR}
chmod -R 775 ${APP_DIR}/backend/storage ${APP_DIR}/backend/bootstrap/cache

# =============================================================================
# BACKEND SETUP
# =============================================================================
log "Setting up Laravel backend..."
cd ${APP_DIR}/backend

# Install dependencies
sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction

# Create .env
cat > .env <<EOF
APP_NAME="TaisarTownHub"
APP_ENV=production
APP_KEY=${APP_KEY}
APP_DEBUG=false
APP_URL=https://${DOMAIN_API}

LOG_CHANNEL=stack
LOG_LEVEL=error
LOG_DEPRECATIONS_CHANNEL=null

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=${DB_NAME}
DB_USERNAME=${DB_USER}
DB_PASSWORD=${DB_PASSWORD}

BROADCAST_DRIVER=log
CACHE_DRIVER=redis
FILESYSTEM_DRIVER=local
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=120

REDIS_HOST=127.0.0.1
REDIS_PASSWORD=${REDIS_PASSWORD}
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=noreply@${DOMAIN_MAIN}
MAIL_PASSWORD=\${MAIL_PASSWORD}
MAIL_ENCRYPTION=ssl
MAIL_FROM_ADDRESS=noreply@${DOMAIN_MAIN}
MAIL_FROM_NAME="\${APP_NAME}"

AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=
AWS_USE_PATH_STYLE_ENDPOINT=false

SANCTUM_STATEFUL_DOMAINS=${DOMAIN_MAIN},www.${DOMAIN_MAIN}
SESSION_DOMAIN=.${DOMAIN_MAIN}
SANCTUM_TOKEN_PREFIX=tth_

CORS_ALLOWED_ORIGINS=https://${DOMAIN_MAIN},https://www.${DOMAIN_MAIN}

TRUSTED_PROXIES=*
TRUSTED_HOSTS=${DOMAIN_API},${DOMAIN_MAIN},www.${DOMAIN_MAIN}

MALWARE_SCAN_ENABLED=true
MALWARE_SCAN_FAIL_CLOSED=true
CLAMAV_SOCKET=unix:///run/clamav/clamd.ctl
QUARANTINE_DISK=local
PRIVATE_VAULT_DISK=local
VAULT_PATH=private-vault

SCHEDULER_ENABLED=true
HORIZON_ENABLED=false

OCTANE_SERVER=swoole
OCTANE_HOST=127.0.0.1
OCTANE_PORT=8080
EOF

# Generate app key if not set
if [[ "${APP_KEY}" == "base64:" ]]; then
    sudo -u www-data php artisan key:generate --force
fi

# Run migrations
sudo -u www-data php artisan migrate --force --no-interaction

# Seed production data (if needed)
# sudo -u www-data php artisan db:seed --class=ProductionSeeder --force

# Optimize
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
sudo -u www-data php artisan event:cache
sudo -u www-data php artisan icons:cache

# Storage link
sudo -u www-data php artisan storage:link

# =============================================================================
# FRONTEND BUILD
# =============================================================================
log "Building React frontend..."
cd ${APP_DIR}/frontend

# Create production env
cat > .env.production <<EOF
VITE_API_URL=https://${DOMAIN_API}/api
VITE_APP_NAME=TaisarTownHub
VITE_APP_ENV=production
EOF

# Install and build
sudo -u www-data pnpm install --frozen-lockfile
sudo -u www-data pnpm run build

# =============================================================================
# SSL CERTIFICATES
# =============================================================================
log "Obtaining SSL certificates..."
certbot --nginx -d ${DOMAIN_MAIN} -d www.${DOMAIN_MAIN} -d ${DOMAIN_API} --non-interactive --agree-tos --email ${EMAIL} --redirect

# Setup auto-renewal
systemctl enable certbot.timer

# =============================================================================
# FIREWALL
# =============================================================================
log "Configuring firewall..."
ufw default deny incoming
ufw default allow outgoing
ufw allow ssh
ufw allow 'Nginx Full'
ufw --force enable

# =============================================================================
# FAIL2BAN
# =============================================================================
log "Configuring Fail2Ban..."
cat > /etc/fail2ban/jail.local <<EOF
[DEFAULT]
bantime = 3600
findtime = 600
maxretry = 5
backend = systemd

[sshd]
enabled = true
port = ssh
filter = sshd
logpath = /var/log/auth.log
maxretry = 3

[nginx-http-auth]
enabled = true
filter = nginx-http-auth
logpath = /var/log/nginx/error.log

[nginx-limit-req]
enabled = true
filter = nginx-limit-req
logpath = /var/log/nginx/error.log
maxretry = 10

[nginx-botsearch]
enabled = true
filter = nginx-botsearch
logpath = /var/log/nginx/access.log
maxretry = 2
EOF

systemctl enable --now fail2ban

# =============================================================================
# BACKUP SCRIPT
# =============================================================================
log "Installing backup script..."
cat > /usr/local/bin/taisartownhub-backup.sh <<'BACKUP_EOF'
#!/bin/bash
set -euo pipefail

BACKUP_DIR="/var/backups/taisartownhub"
DATE=$(date +%Y%m%d_%H%M%S)
RETENTION_DAYS=30

mkdir -p ${BACKUP_DIR}/{database,files,config}

# Database backup
mysqldump --single-transaction --routines --triggers -u taisartownhub -p"${DB_PASSWORD}" taisartownhub | gzip > ${BACKUP_DIR}/database/db_${DATE}.sql.gz

# Files backup (storage, uploads)
tar -czf ${BACKUP_DIR}/files/storage_${DATE}.tar.gz -C /var/www/taisartownhub/backend storage/app/private-vault storage/app/public 2>/dev/null || true

# Config backup
cp /var/www/taisartownhub/backend/.env ${BACKUP_DIR}/config/env_${DATE}.bak
cp /etc/nginx/sites-available/taisartownhub.conf ${BACKUP_DIR}/config/nginx_${DATE}.conf
cp /etc/supervisor/conf.d/taisartownhub.conf ${BACKUP_DIR}/config/supervisor_${DATE}.conf

# Cleanup old backups
find ${BACKUP_DIR} -type f -mtime +${RETENTION_DAYS} -delete

echo "Backup completed: ${DATE}"
BACKUP_EOF

chmod +x /usr/local/bin/taisartownhub-backup.sh

# Add daily cron
echo "0 2 * * * root /usr/local/bin/taisartownhub-backup.sh >> /var/log/taisartownhub-backup.log 2>&1" > /etc/cron.d/taisartownhub-backup

# =============================================================================
# HEALTH CHECK
# =============================================================================
log "Running health checks..."

# Wait for services
sleep 5

# Check services
systemctl is-active --quiet nginx || error "Nginx not running"
systemctl is-active --quiet php8.3-fpm || error "PHP-FPM not running"
systemctl is-active --quiet mysql || error "MySQL not running"
systemctl is-active --quiet redis-server || error "Redis not running"
systemctl is-active --quiet supervisor || error "Supervisor not running"
systemctl is-active --quiet clamav-daemon || warn "ClamAV daemon not running"

# Check HTTP endpoints
curl -sf http://localhost/health >/dev/null || warn "Frontend health check failed"
curl -sf http://localhost:8080/health >/dev/null || warn "Backend health check failed (Octane)"
curl -sf http://localhost/api/health >/dev/null || warn "Backend health check failed (PHP-FPM)"

# Check queue workers
supervisorctl status | grep -q "taisartownhub-queue.*RUNNING" || warn "Queue workers not running"

# Check scheduler
supervisorctl status | grep -q "taisartownhub-scheduler.*RUNNING" || warn "Scheduler not running"

# =============================================================================
# FINAL OUTPUT
# =============================================================================
log "=========================================="
log "TaisarTownHub VPS Deployment Complete!"
log "=========================================="
log ""
log "Frontend: https://${DOMAIN_MAIN}"
log "Backend API: https://${DOMAIN_API}"
log ""
log "Credentials saved to: /root/.mysql_credentials"
log ""
log "Next steps:"
log "1. Update DNS A records for ${DOMAIN_MAIN} and ${DOMAIN_API} to this VPS IP"
log "2. Set MAIL_PASSWORD in /var/www/taisartownhub/backend/.env"
log "3. Configure Hostinger DNS to point to this VPS"
log "4. Run smoke tests: curl -I https://${DOMAIN_API}/health"
log "5. Monitor logs: tail -f /var/log/supervisor/taisartownhub-*.log"
log ""
log "Backup script: /usr/local/bin/taisartownhub-backup.sh (runs daily at 2 AM)"
log "=========================================="