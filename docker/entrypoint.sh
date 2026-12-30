#!/bin/sh
# EasyIT AI Workspace container start-up.
#
# One command is enough:  docker run -d -p 127.0.0.1:8080:8080 -v easyit-ai:/app/storage ghcr.io/easybdit/easyit-ai-workspace
# With no settings it uses SQLite inside the volume, makes and keeps its own APP_KEY,
# migrates, and runs the queue worker and scheduler in the same container.
# docker compose (MySQL, separate worker containers) sets its own values and skips this.
set -e
cd "${APP_DIR:-/app}"

DATA_DIR="${EASYIT_DATA_DIR:-$PWD/storage/app}"
mkdir -p "$DATA_DIR"

# A key made on first start is kept in the volume, so sign-ins and saved API keys survive updates.
if [ -z "$APP_KEY" ]; then
  # Worker containers (compose) wait for the web container to make the key, so all share one.
  if [ "${RUN_MIGRATIONS:-true}" != "true" ]; then
    i=0
    while [ ! -s "$DATA_DIR/.app_key" ] && [ $i -lt 60 ]; do sleep 2; i=$((i + 1)); done
  fi
  if [ ! -s "$DATA_DIR/.app_key" ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$DATA_DIR/.app_key"
    chmod 600 "$DATA_DIR/.app_key"
    echo "Made a new APP_KEY and saved it in the data volume."
  fi
  APP_KEY="$(cat "$DATA_DIR/.app_key")"
  export APP_KEY
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
  export DB_CONNECTION=sqlite
  export DB_DATABASE="${DB_DATABASE:-$DATA_DIR/database.sqlite}"
  [ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"
fi

# Only one container runs migrations; compose turns this off for the worker containers.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force
  php artisan storage:link >/dev/null 2>&1 || true
fi
php artisan config:cache >/dev/null
# A fresh install: show the one-time code for the owner account (also: docker exec <name> php artisan easyit:setup-code).
php artisan easyit:setup-code || true
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null

# All-in-one: run the queue worker (file indexing, model downloads) and the scheduler
# (daily backup) next to the web server, restarting them if they stop.
if [ "${EASYIT_ALL_IN_ONE:-true}" = "true" ] && [ "$1" = "frankenphp" ]; then
  ( while true; do php artisan queue:work --sleep=2 --tries=3 --timeout=3700 || true; sleep 3; done ) &
  ( while true; do php artisan schedule:work || true; sleep 3; done ) &
fi

echo "EasyIT AI Workspace is starting on port 8080. Open http://localhost:8080 (or the port you mapped)."
exec "$@"
