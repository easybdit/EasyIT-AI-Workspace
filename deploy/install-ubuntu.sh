#!/usr/bin/env bash
# EasyIT AI Workspace: one-command install on Ubuntu 24.04 or 26.04 (also Nokshi Server).
# Run from the app folder as root:   sudo bash deploy/install-ubuntu.sh your-domain.com
# Installs Nginx, PHP-FPM, MySQL 8, Node, builds the app, and sets up the
# queue worker and scheduler as systemd services. Add HTTPS afterwards with:
#   sudo apt install certbot python3-certbot-nginx && sudo certbot --nginx -d your-domain.com
set -euo pipefail

DOMAIN="${1:-_}"
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PHP_VER="${PHP_VER:-8.3}"
DB_NAME="easyit_ai"
DB_USER="easyit"

if [ "$(id -u)" -ne 0 ]; then echo "Please run with sudo." >&2; exit 1; fi

echo "==> Installing packages"
apt-get update -y
DEBIAN_FRONTEND=noninteractive apt-get install -y nginx mysql-server unzip git curl \
  "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-mysql" "php${PHP_VER}-sqlite3" "php${PHP_VER}-mbstring" \
  "php${PHP_VER}-xml" "php${PHP_VER}-curl" "php${PHP_VER}-zip" "php${PHP_VER}-gd" "php${PHP_VER}-intl" "php${PHP_VER}-bcmath"
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
fi
if ! command -v node >/dev/null; then
  DEBIAN_FRONTEND=noninteractive apt-get install -y nodejs npm
fi

echo "==> Database"
DB_PASS="$(openssl rand -hex 16)"
mysql -e "CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
mysql -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}'; GRANT ALL ON ${DB_NAME}.* TO '${DB_USER}'@'localhost'; FLUSH PRIVILEGES;"

echo "==> App"
cd "$APP_DIR"
if [ ! -f .env ]; then cp .env.example .env; fi
set_env() { if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi; }
set_env APP_ENV production
set_env APP_DEBUG false
set_env APP_URL "http://${DOMAIN/_/localhost}"
set_env DB_CONNECTION mysql
set_env DB_HOST 127.0.0.1
set_env DB_DATABASE "$DB_NAME"
set_env DB_USERNAME "$DB_USER"
set_env DB_PASSWORD "$DB_PASS"
set_env QUEUE_CONNECTION database
set_env EASYIT_ALLOW_REGISTRATION false

composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund && npm run build && rm -rf node_modules
grep -q "^APP_KEY=base64" .env || php artisan key:generate --force
php artisan migrate --force
php artisan storage:link || true
php artisan config:cache && php artisan route:cache && php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

echo "==> Nginx"
cat > /etc/nginx/sites-available/easyit-ai <<NGINX
server {
    listen 80;
    server_name ${DOMAIN};
    root ${APP_DIR}/public;
    index index.php;
    client_max_body_size 30M;

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }

    # Uploaded files are served as files, never run as PHP.
    location ^~ /storage/ { try_files \$uri =404; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php${PHP_VER}-fpm.sock;
        # Chat replies stream: do not buffer them.
        fastcgi_buffering off;
        fastcgi_read_timeout 600s;
    }

    location ~ /\.(?!well-known) { deny all; }
}
NGINX
ln -sf /etc/nginx/sites-available/easyit-ai /etc/nginx/sites-enabled/easyit-ai
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

echo "==> Background services"
cat > /etc/systemd/system/easyit-ai-queue.service <<UNIT
[Unit]
Description=EasyIT AI Workspace queue worker
After=network.target mysql.service
[Service]
User=www-data
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php artisan queue:work --sleep=2 --tries=3 --timeout=3700
Restart=always
[Install]
WantedBy=multi-user.target
UNIT
cat > /etc/systemd/system/easyit-ai-scheduler.service <<UNIT
[Unit]
Description=EasyIT AI Workspace scheduler (daily backup)
After=network.target mysql.service
[Service]
User=www-data
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php artisan schedule:work
Restart=always
[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now easyit-ai-queue easyit-ai-scheduler

echo
echo "Done. Open http://${DOMAIN/_/this-server-ip} and create the first account: it becomes the owner."
echo "The database password is saved in ${APP_DIR}/.env."
