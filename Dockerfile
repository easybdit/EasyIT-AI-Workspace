# EasyIT AI Workspace: one image for the web app, the queue worker and the scheduler.
# FrankenPHP serves PHP directly and streams replies without buffering.
#
# Quick start, no settings needed (SQLite, key and workers handled inside):
#   docker run -d -p 127.0.0.1:8080:8080 -v easyit-ai:/app/storage --add-host=host.docker.internal:host-gateway \
#     --name easyit-ai --restart unless-stopped ghcr.io/easybdit/easyit-ai-workspace:latest

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY vite.config.js ./
RUN npm run build

FROM dunglas/frankenphp:1-php8.4-bookworm AS app
RUN install-php-extensions pdo_mysql pdo_sqlite intl zip gd bcmath opcache pcntl redis
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
    && rm -rf tests node_modules .git \
    && mkdir -p storage/framework/{cache,sessions,views} storage/app/public storage/logs database \
    && chown -R www-data:www-data storage bootstrap/cache database
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint
ENV APP_NAME="EasyIT AI Workspace" APP_ENV=production APP_DEBUG=false APP_URL=http://localhost:8080 \
    LOG_CHANNEL=stderr SERVER_NAME=:8080 \
    SESSION_DRIVER=database QUEUE_CONNECTION=database CACHE_STORE=database FILESYSTEM_DISK=local \
    EASYIT_MODE=selfhosted EASYIT_ALLOW_REGISTRATION=false EASYIT_IN_DOCKER=true
VOLUME ["/app/storage"]
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/up") === false ? 1 : 0);'
EXPOSE 8080
USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
