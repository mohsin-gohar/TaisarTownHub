#!/bin/bash
# LEGACY / DEPRECATED — NATIVE HOST INSTALL (NOT AUTHORITATIVE)
# -----------------------------------------------------------------------------
# This script is the older native PHP-FPM/MySQL/Redis/ClamAV host install.
# It is NOT the authoritative production architecture for Hostinger VPS.
#
# Authoritative architecture: Docker Compose (docker-compose.yml) with the
# deployment workflow in deployment/hostinger-vps/.
#
# DANGER: This script pins an old branch, installs services on the host, and
# is incompatible with the Docker Compose stack. Do not use it for normal
# deployments. It is retained only for historical reference/audit.
#
# To run intentionally (NOT RECOMMENDED), you must set:
#   ALLOW_LEGACY_NATIVE_DEPLOY=I_UNDERSTAND
# -----------------------------------------------------------------------------

set -euo pipefail

if [[ "${ALLOW_LEGACY_NATIVE_DEPLOY:-}" != "I_UNDERSTAND" ]]; then
  echo "[LEGACY BLOCKED] deployment/scripts/vps-deploy.sh is deprecated." >&2
  echo "Use deployment/hostinger-vps/deploy.sh (Docker Compose, authoritative)." >&2
  echo "If you intentionally need the legacy native path, export ALLOW_LEGACY_NATIVE_DEPLOY=I_UNDERSTAND." >&2
  exit 1
fi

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

# Copy nginx config (will be available after git clone)
# For now, create minimal config to pass nginx -t
cat > /etc/nginx/sites-available/taisartownhub.conf <<'NGINX_EOF'
server {
    listen 80;
    listen [::]:80;
    server_name taisartownhub.com www.taisartownhub.com api.taisartownhub.com;
    root /var/www/taisartownhub/frontend/dist;
    index index.html;
    location / { try_files $uri $uri/ /index.html; }
    location /api/ { return 503; }
}
server {
    listen 80;
    listen [::]:80;
    server_name api.taisartownhub.com;
    root /var/www/taisartownhub/backend/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ { fastcgi_pass unix:/run/php/php8.3-fpm.sock; include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
}
NGINX_EOF

ln -sf /etc/nginx/sites-available/taisartownhub.conf /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default

# Test and reload
nginx -t && systemctl reload nginx

# =============================================================================
# PHP-FPM POOL
# =============================================================================
log "Configuring PHP-FPM pool..."
cat > /etc/php/8.3/fpm/pool.d/taisartownhub.conf <<'PHP_FPM_EOF'
[taisartownhub]
user = www-data
group = www-data
listen = /run/php/php8.3-fpm.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = dynamic
pm.max_children = 50
pm.start_servers = 5
pm.min_spare_servers = 5
pm.max_spare_servers = 20
pm.process_idle_timeout = 10s
pm.max_requests = 500

rlimit_files = 65535
rlimit_core = 0

php_admin_value[error_log] = /var/log/php8.3-fpm/taisartownhub-error.log
php_admin_flag[log_errors] = on
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 50M
php_admin_value[post_max_size] = 50M
php_admin_value[max_execution_time] = 300
php_admin_value[max_input_time] = 300
php_admin_value[max_input_vars] = 3000

php_admin_value[disable_functions] = exec,passthru,shell_exec,system,proc_open,popen,curl_exec,curl_multi_exec,parse_ini_file,show_source,pcntl_exec,pcntl_fork,pcntl_signal,pcntl_waitpid,pcntl_wexitstatus,pcntl_wifexited,pcntl_wifsignaled,pcntl_wifstopped,pcntl_wstopsig
php_admin_flag[expose_php] = off

php_admin_value[opcache.enable] = 1
php_admin_value[opcache.enable_cli] = 0
php_admin_value[opcache.memory_consumption] = 256
php_admin_value[opcache.interned_strings_buffer] = 16
php_admin_value[opcache.max_accelerated_files] = 20000
php_admin_value[opcache.revalidate_freq] = 0
php_admin_value[opcache.validate_timestamps] = 0
php_admin_value[opcache.save_comments] = 1
php_admin_value[opcache.fast_shutdown] = 1

php_admin_value[session.save_handler] = redis
php_admin_value[session.save_path] = "tcp://127.0.0.1:6379?prefix=taisartownhub:session:"

access.log = /var/log/php8.3-fpm/taisartownhub-access.log
access.format = "%R - %u %t \"%m %r\" %s %f %{mili}d %{kilo}M %C%%"
PHP_FPM_EOF

mkdir -p /var/log/php8.3-fpm
chown www-data:www-data /var/log/php8.3-fpm
systemctl reload php8.3-fpm

# =============================================================================
# SUPERVISOR
# =============================================================================
log "Installing Supervisor..."
apt-get install -y supervisor

cat > /etc/supervisor/conf.d/taisartownhub.conf <<'SUPERVISOR_EOF'
[program:taisartownhub-queue-default]
command=php /var/www/taisartownhub/backend/artisan queue:work --queue=default --sleep=3 --tries=3 --max-time=3600 --memory=256
autostart=true
autorestart=true
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
redirect_stderr=true
stdout_logfile=/var/log/supervisor/taisartownhub-queue-default.log
stdout_logfile_maxbytes=50MB
stdout_logfile_backups=10
environment=APP_ENV=production

[program:taisartownhub-scheduler]
command=php /var/www/taisartownhub/backend/artisan schedule:work --no-interaction
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/supervisor/taisartownhub-scheduler.log
stdout_logfile_maxbytes=50MB
stdout_logfile_backups=10
environment=APP_ENV=production
SUPERVISOR_EOF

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

# Create .env (preserve APP_KEY if already exists)
if [[ -f .env ]]; then
    log "Existing .env found, preserving APP_KEY..."
    EXISTING_KEY=$(grep '^APP_KEY=' .env | cut -d= -f2-)
    [[ -n "${EXISTING_KEY}" ]] && APP_KEY="${EXISTING_KEY}"
fi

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
EOF

# Generate app key if not set
if [[ "${APP_KEY}" == "base64:" ]]; then
    sudo -u www-data php artisan key:generate --force
fi

# BACKUP BEFORE MIGRATIONS (initial empty DB backup)
log "Creating pre-migration database backup..."
mkdir -p /var/backups/taisartownhub/database
mysqldump --single-transaction --routines --triggers -u "${DB_USER}" -p"${DB_PASSWORD}" "${DB_NAME}" | gzip > /var/backups/taisartownhub/database/db_pre_migration_$(date +%Y%m%d_%H%M%S).sql.gz

# Run migrations
log "Running database migrations..."
sudo -u www-data php artisan migrate --force --no-interaction

# Optimize
log "Optimizing Laravel..."
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
sudo -u www-data php artisan event:cache
sudo -u www-data php artisan icons:cache

# Storage link
sudo -u www-data php artisan storage:link

# =============================================================================
# REPLACE NGINX CONFIG WITH PRODUCTION VERSION
# =============================================================================
log "Installing production Nginx configuration..."
cp ${APP_DIR}/deployment/nginx/taisartownhub.conf /etc/nginx/sites-available/taisartownhub.conf
nginx -t && systemctl reload nginx

# =============================================================================
# REPLACE PHP-FPM POOL WITH PRODUCTION VERSION
# =============================================================================
log "Installing production PHP-FPM pool..."
cp ${APP_DIR}/deployment/scripts/php-fpm-taisartownhub.conf /etc/php/8.3/fpm/pool.d/taisartownhub.conf
systemctl reload php8.3-fpm

# =============================================================================
# REPLACE SUPERVISOR CONFIG WITH PRODUCTION VERSION
# =============================================================================
log "Installing production Supervisor configuration..."
cp ${APP_DIR}/deployment/supervisor/taisartownhub.conf /etc/supervisor/conf.d/taisartownhub.conf
supervisorctl reread && supervisorctl update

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

# Load DB password from credentials
if [[ -f /root/.mysql_credentials ]]; then
    source /root/.mysql_credentials
fi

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

# Check HTTP endpoints (HTTP before SSL)
curl -sf http://localhost/health >/dev/null || warn "Frontend health check failed"
curl -sf http://localhost/api/health >/dev/null || warn "Backend health check failed (PHP-FPM)"

# Check queue workers
supervisorctl status | grep -q "taisartownhub-queue-default.*RUNNING" || warn "Queue workers not running"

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
log "4. Run smoke tests: /usr/local/bin/taisartownhub-smoke-tests.sh"
log "5. Monitor logs: tail -f /var/log/supervisor/taisartownhub-*.log"
log ""
log "Backup script: /usr/local/bin/taisartownhub-backup.sh (runs daily at 2 AM)"
log "=========================================="