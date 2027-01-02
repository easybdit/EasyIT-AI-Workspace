#!/usr/bin/env bash
# Makes the ready-to-run app bundle that the no-Docker installers download from a GitHub release:
# PHP packages (no dev tools) and the built screens included, so the user needs no Composer or Node.
# Run from the project folder after: composer install --no-dev --optimize-autoloader && npm ci && npm run build
#   scripts/make-bundle.sh [output folder, default dist]
set -euo pipefail

OUT="${1:-dist}"
NAME="easyit-ai-workspace"
[ -f public/build/manifest.json ] || { echo "Run npm run build first." >&2; exit 1; }
[ -d vendor ] || { echo "Run composer install --no-dev first." >&2; exit 1; }

rm -rf "$OUT/$NAME" "$OUT/$NAME-app.tar.gz" "$OUT/$NAME-app.zip"
mkdir -p "$OUT/$NAME"

tar -cf - \
  --exclude=./.git --exclude=./.github --exclude=./node_modules --exclude=./tests --exclude=./site \
  --exclude=./dist --exclude="./$OUT" --exclude=./.env --exclude=./public/hot --exclude=./public/storage \
  --exclude='./database/*.sqlite' --exclude='./storage/logs/*.log' --exclude=./storage/app/backups \
  --exclude=./storage/app/.app_key --exclude=./storage/app/database.sqlite \
  --exclude='./storage/framework/cache/data/*' --exclude='./storage/framework/sessions/*' \
  --exclude='./storage/framework/views/*.php' --exclude='./bootstrap/cache/*.php' \
  --exclude=./.phpunit.cache --exclude=./.phpunit.result.cache . \
  | tar -xf - -C "$OUT/$NAME"

git rev-parse --short HEAD > "$OUT/$NAME/.bundle-version" 2>/dev/null || date -u +%Y%m%d%H%M > "$OUT/$NAME/.bundle-version"

( cd "$OUT" && tar -czf "$NAME-app.tar.gz" "$NAME" )
if command -v zip >/dev/null 2>&1; then
  ( cd "$OUT" && zip -qr "$NAME-app.zip" "$NAME" )
else
  ( cd "$OUT" && python3 -c "import shutil; shutil.make_archive('$NAME-app', 'zip', '.', '$NAME')" )
fi
rm -rf "$OUT/$NAME"
ls -la "$OUT"
