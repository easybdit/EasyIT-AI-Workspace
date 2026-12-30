#!/usr/bin/env bash
# EasyIT AI Workspace installer for Linux and macOS.
#   curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | bash
#
# Two ways, same app:
#   Docker (first choice when Docker is installed and running): your data stays in the "easyit-ai" volume.
#   Without Docker: downloads one small program (FrankenPHP, PHP built in) and the ready-made app into
#     ~/.easyit-ai-workspace, then adds the "easyit-ai" command (start, stop, status, update, uninstall).
# Run it again any time to update; your chats and files are kept.
#
# Options (environment variables):
#   EASYIT_NATIVE=1        install without Docker, even when Docker is there
#   EASYIT_DOCKER=1        use Docker only, never the no-Docker way
#   EASYIT_PORT=8080       port to open in the browser
#   EASYIT_IMAGE, EASYIT_NAME   Docker image and container name
#   EASYIT_WITH_OLLAMA=1   (Docker way) also run Ollama in Docker, using an NVIDIA GPU when one is found
#   EASYIT_HOME            (no-Docker way) install folder, default ~/.easyit-ai-workspace
#   EASYIT_LISTEN=0.0.0.0  (no-Docker way) let other computers on your network open it (default: this computer only)
#   curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | EASYIT_NATIVE=1 bash
set -euo pipefail

PORT="${EASYIT_PORT:-8080}"
IMAGE="${EASYIT_IMAGE:-ghcr.io/easybdit/easyit-ai-workspace:latest}"
NAME="${EASYIT_NAME:-easyit-ai}"
URL="http://localhost:${PORT}"
REPO="easybdit/EasyIT-AI-Workspace"
EASYIT_HOME="${EASYIT_HOME:-$HOME/.easyit-ai-workspace}"
APP_URL_DL="${EASYIT_APP_URL:-https://github.com/${REPO}/releases/latest/download/easyit-ai-workspace-app.tar.gz}"

say() { printf '\033[1;35m==>\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mError:\033[0m %s\n' "$*" >&2; exit 1; }

# Asks a yes/no question on the terminal, even when this script comes through "curl | bash".
ask() {
  local question="$1" default="$2" answer=""
  if { exec 3</dev/tty; } 2>/dev/null; then
    printf '%s ' "$question" >/dev/tty
    read -r answer <&3 || answer=""
    exec 3<&-
  else
    answer="$default"
  fi
  answer="${answer:-$default}"
  case "$answer" in [Yy]*) return 0 ;; *) return 1 ;; esac
}

open_browser() {
  command -v open >/dev/null 2>&1 && open "$1" >/dev/null 2>&1 && return 0
  command -v xdg-open >/dev/null 2>&1 && xdg-open "$1" >/dev/null 2>&1 || true
}

# ---------------------------------------------------------------- Docker way

install_docker() {
  say "Downloading ${IMAGE}"
  docker pull "$IMAGE" || docker image inspect "$IMAGE" >/dev/null 2>&1 \
    || fail "Could not download ${IMAGE}. Check the internet connection (a private image needs: docker login ghcr.io)."

  NET_ARGS=()
  if [ "${EASYIT_WITH_OLLAMA:-0}" = "1" ]; then
    if [ "$(uname -s)" = "Darwin" ]; then
      echo "    Note: on a Mac, Ollama in Docker cannot use the Apple GPU and is much slower."
      echo "    Installing the Ollama app from https://ollama.com is the better choice there."
    fi
    docker network inspect easyit-net >/dev/null 2>&1 || docker network create easyit-net >/dev/null
    GPU=()
    if command -v nvidia-smi >/dev/null 2>&1 && nvidia-smi >/dev/null 2>&1; then
      GPU=(--gpus all)
      say "NVIDIA GPU found: Ollama will use it"
    fi
    say "Starting Ollama in Docker"
    docker pull ollama/ollama:latest
    docker rm -f easyit-ollama >/dev/null 2>&1 || true
    docker run -d --name easyit-ollama --restart unless-stopped --network easyit-net --network-alias ollama \
      -v easyit-ollama:/root/.ollama ${GPU[@]+"${GPU[@]}"} ollama/ollama:latest >/dev/null
    NET_ARGS=(--network easyit-net -e OLLAMA_URL=http://ollama:11434)
  fi

  if docker ps -a --format '{{.Names}}' | grep -qx "$NAME"; then
    say "Replacing the old container (your data is kept)"
    docker rm -f "$NAME" >/dev/null
  fi

  say "Starting EasyIT AI Workspace on port ${PORT}"
  docker run -d --name "$NAME" --restart unless-stopped \
    -p "${PORT}:8080" \
    -v easyit-ai:/app/storage \
    -e APP_URL="$URL" \
    --add-host=host.docker.internal:host-gateway \
    ${NET_ARGS[@]+"${NET_ARGS[@]}"} "$IMAGE" >/dev/null

  say "Waiting for it to be ready"
  for _ in $(seq 1 60); do
    if curl -fs "${URL}/up" >/dev/null 2>&1; then
      say "Ready: ${URL}"
      echo "    The first account you create becomes the owner."
      if [ "${EASYIT_WITH_OLLAMA:-0}" = "1" ]; then
        echo "    Ollama runs in Docker too. The setup page will suggest models for this computer."
      elif ! curl -fs http://127.0.0.1:11434/api/tags >/dev/null 2>&1; then
        echo "    For free local AI, install Ollama from https://ollama.com (the setup page finds it),"
        echo "    or run this installer again with EASYIT_WITH_OLLAMA=1 to start Ollama in Docker."
      fi
      open_browser "$URL"
      exit 0
    fi
    sleep 2
  done
  fail "It did not start in 2 minutes. See what happened with: docker logs ${NAME}"
}

# ---------------------------------------------------------------- No-Docker way

frankenphp_asset() {
  local os arch
  os="$(uname -s)"; arch="$(uname -m)"
  case "$os/$arch" in
    Linux/x86_64|Linux/amd64) echo frankenphp-linux-x86_64 ;;
    Linux/aarch64|Linux/arm64) echo frankenphp-linux-aarch64 ;;
    Darwin/arm64) echo frankenphp-mac-arm64 ;;
    Darwin/x86_64) echo frankenphp-mac-x86_64 ;;
    *) fail "The no-Docker way does not support ${os} ${arch} yet. Please use Docker." ;;
  esac
}

# The "easyit-ai" command that starts, stops, updates and removes the no-Docker install.
write_control_script() {
  cat > "$EASYIT_HOME/easyit-ai" <<'CTL'
#!/usr/bin/env bash
# EasyIT AI Workspace (no-Docker install). Usage: easyit-ai start|stop|restart|status|open|logs|update|uninstall
set -euo pipefail
SELF="$0"
[ -L "$SELF" ] && SELF="$(readlink "$SELF")"
HOME_DIR="$(cd "$(dirname "$SELF")" && pwd)"
[ -n "$HOME_DIR" ] && [ "$HOME_DIR" != "/" ] || { echo "Cannot find the install folder." >&2; exit 1; }
. "$HOME_DIR/settings"
APP="$HOME_DIR/app"
PHP="$HOME_DIR/bin/php"
FRANKEN="$HOME_DIR/bin/frankenphp"
RUN="$HOME_DIR/run"
LOGS="$APP/storage/logs"
URL="http://localhost:${PORT}"
export PHP_BINARY="$PHP" PHP_INI_SCAN_DIR=":$HOME_DIR/php.d"
mkdir -p "$RUN"

has_service() { [ -f "$HOME/.config/systemd/user/easyit-ai.service" ] && systemctl --user show-environment >/dev/null 2>&1; }
is_running() { curl -fs "$URL/up" >/dev/null 2>&1; }

prepare() {
  cd "$APP"
  "$PHP" artisan migrate --force >/dev/null
  "$PHP" artisan storage:link >/dev/null 2>&1 || true
  "$PHP" artisan config:cache >/dev/null
  "$PHP" artisan route:cache >/dev/null
  "$PHP" artisan view:cache >/dev/null
}

loop() {
  local child=""
  trap '[ -n "$child" ] && kill "$child" 2>/dev/null; exit 0' TERM INT
  while true; do "$@" & child=$!; wait "$child" || true; sleep 3; done
}

# Runs everything in the foreground: web server, background worker (file indexing, model downloads)
# and scheduler (daily backup). Stopping this stops all three.
run() {
  prepare
  cd "$APP"
  PIDS=""
  trap 'for p in $PIDS; do kill "$p" 2>/dev/null || true; done; wait 2>/dev/null; exit 0' TERM INT
  loop "$PHP" artisan queue:work --sleep=2 --tries=3 --timeout=3700 >>"$LOGS/worker.log" 2>&1 &
  PIDS="$PIDS $!"
  loop "$PHP" artisan schedule:work >>"$LOGS/scheduler.log" 2>&1 &
  PIDS="$PIDS $!"
  "$FRANKEN" php-server --root "$APP/public" --listen "${LISTEN}:${PORT}" >>"$LOGS/web.log" 2>&1 &
  WEB=$!
  PIDS="$PIDS $WEB"
  echo $$ > "$RUN/easyit-ai.pid"
  wait "$WEB" || true
  for p in $PIDS; do kill "$p" 2>/dev/null || true; done
  wait 2>/dev/null || true
}

start() {
  if is_running; then echo "EasyIT AI Workspace is already running: $URL"; return 0; fi
  if has_service; then
    systemctl --user start easyit-ai
  else
    nohup "$HOME_DIR/easyit-ai" run >>"$LOGS/web.log" 2>&1 </dev/null &
  fi
  for _ in $(seq 1 60); do
    if is_running; then echo "EasyIT AI Workspace is running: $URL"; return 0; fi
    sleep 1
  done
  echo "It did not start in 1 minute. See: $LOGS/web.log and $LOGS/laravel.log" >&2
  return 1
}

stop() {
  if has_service; then systemctl --user stop easyit-ai || true; fi
  if [ -f "$RUN/easyit-ai.pid" ]; then
    pid="$(cat "$RUN/easyit-ai.pid")"
    kill "$pid" 2>/dev/null || true
    for _ in $(seq 1 20); do kill -0 "$pid" 2>/dev/null || break; sleep 0.5; done
    rm -f "$RUN/easyit-ai.pid"
  fi
  echo "EasyIT AI Workspace is stopped."
}

case "${1:-}" in
  run) run ;;
  start) start ;;
  stop) stop ;;
  restart) stop; start ;;
  status) if is_running; then echo "Running: $URL"; else echo "Not running. Start it with: easyit-ai start"; fi ;;
  open) start && { command -v open >/dev/null 2>&1 && open "$URL" || xdg-open "$URL" >/dev/null 2>&1 || echo "Open $URL"; } ;;
  logs) tail -n 50 -f "$LOGS/laravel.log" "$LOGS/web.log" "$LOGS/worker.log" ;;
  update) EASYIT_HOME="$HOME_DIR" EASYIT_PORT="$PORT" EASYIT_NATIVE=1 bash -c "$(curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh)" ;;
  uninstall)
    stop || true
    if has_service; then systemctl --user disable easyit-ai >/dev/null 2>&1 || true; fi
    rm -f "$HOME/.config/systemd/user/easyit-ai.service" "$HOME/.local/share/applications/easyit-ai-workspace.desktop"
    [ -L "$HOME/.local/bin/easyit-ai" ] && rm -f "$HOME/.local/bin/easyit-ai"
    printf 'Also delete your chats, files and settings? Type DELETE to delete them, or press Enter to keep them: '
    read -r answer </dev/tty || answer=""
    if [ "$answer" = "DELETE" ]; then
      rm -rf "${HOME_DIR:?}"
      echo "EasyIT AI Workspace and all its data are removed."
    else
      mkdir -p "${HOME_DIR:?}/saved-data"
      mv "$APP/storage" "$HOME_DIR/saved-data/storage"
      mv "$APP/.env" "$HOME_DIR/saved-data/.env"
      rm -rf "${APP:?}" "${HOME_DIR:?}/bin" "${HOME_DIR:?}/php.d" "${RUN:?}"
      echo "EasyIT AI Workspace is removed. Your data is kept in $HOME_DIR/saved-data"
      echo "and comes back if you install again."
    fi
    ;;
  *) echo "Usage: easyit-ai start | stop | restart | status | open | logs | update | uninstall" ;;
esac
CTL
  chmod +x "$EASYIT_HOME/easyit-ai"
}

set_env() { # set_env FILE KEY VALUE
  local file="$1" key="$2" value="$3"
  if grep -q "^${key}=" "$file"; then
    grep -v "^${key}=" "$file" > "$file.tmp" && mv "$file.tmp" "$file"
  fi
  printf '%s=%s\n' "$key" "$value" >> "$file"
}

install_native() {
  local listen="${EASYIT_LISTEN:-127.0.0.1}" asset tmp
  command -v curl >/dev/null 2>&1 || fail "curl is needed. Install it first (Ubuntu: sudo apt install curl)."
  command -v tar >/dev/null 2>&1 || fail "tar is needed."
  [ -n "$EASYIT_HOME" ] && [ "$EASYIT_HOME" != "/" ] && [ "$EASYIT_HOME" != "$HOME" ] || fail "EASYIT_HOME must be its own folder."
  mkdir -p "$EASYIT_HOME/bin" "$EASYIT_HOME/php.d" "$EASYIT_HOME/run"
  TMP_DIR="$(mktemp -d "$EASYIT_HOME/download.XXXXXX")"; tmp="$TMP_DIR"
  trap 'rm -rf "${TMP_DIR:?}"' EXIT

  # Stop a running copy before changing files.
  if [ -x "$EASYIT_HOME/easyit-ai" ] && [ -d "$EASYIT_HOME/app" ]; then "$EASYIT_HOME/easyit-ai" stop >/dev/null 2>&1 || true; fi

  asset="$(frankenphp_asset)"
  say "Downloading FrankenPHP (PHP web server in one file)"
  curl -fL --progress-bar -o "$tmp/frankenphp" \
    "${EASYIT_FRANKENPHP_URL:-https://github.com/php/frankenphp/releases/latest/download/${asset}}" \
    || fail "Could not download FrankenPHP. Check the internet connection."
  chmod +x "$tmp/frankenphp"
  "$tmp/frankenphp" version >/dev/null 2>&1 || fail "The downloaded FrankenPHP does not run on this computer. Please use Docker."
  mv "$tmp/frankenphp" "$EASYIT_HOME/bin/frankenphp"
  printf '#!/bin/sh\nexec "$(dirname "$0")/frankenphp" php-cli "$@"\n' > "$EASYIT_HOME/bin/php"
  chmod +x "$EASYIT_HOME/bin/php"
  printf 'memory_limit=512M\nupload_max_filesize=25M\npost_max_size=30M\nmax_execution_time=0\n' > "$EASYIT_HOME/php.d/easyit.ini"

  say "Downloading EasyIT AI Workspace"
  curl -fL --progress-bar -o "$tmp/app.tar.gz" "$APP_URL_DL" \
    || fail "Could not download the app from ${APP_URL_DL}. A release (for example v0.1.0) must exist on GitHub."
  mkdir -p "$tmp/new"
  tar -xzf "$tmp/app.tar.gz" -C "$tmp/new"
  [ -f "$tmp/new/easyit-ai-workspace/artisan" ] || fail "The downloaded app looks broken. Try again later."

  export PHP_BINARY="$EASYIT_HOME/bin/php" PHP_INI_SCAN_DIR=":$EASYIT_HOME/php.d"
  local new="$tmp/new/easyit-ai-workspace" old="$EASYIT_HOME/app"
  if [ -d "$old/storage" ]; then
    say "Updating: your chats, files and settings are kept"
    if ( cd "$old" && "$PHP_BINARY" artisan easyit:backup >/dev/null 2>&1 ); then echo "    Made a backup first (Health page > Backups)."; fi
    rm -rf "${new:?}/storage"
    mv "$old/storage" "$new/storage"
    [ -f "$old/.env" ] && cp "$old/.env" "$new/.env"
  elif [ -d "$EASYIT_HOME/saved-data/storage" ]; then
    say "Bringing back your saved data"
    rm -rf "${new:?}/storage"
    mv "$EASYIT_HOME/saved-data/storage" "$new/storage"
    [ -f "$EASYIT_HOME/saved-data/.env" ] && mv "$EASYIT_HOME/saved-data/.env" "$new/.env"
    rm -rf "${EASYIT_HOME:?}/saved-data"
  fi
  mkdir -p "$new/storage/app/public" "$new/storage/framework/cache/data" "$new/storage/framework/sessions" \
    "$new/storage/framework/views" "$new/storage/logs" "$new/bootstrap/cache"
  rm -f "$new"/bootstrap/cache/*.php

  local first=0
  if [ ! -f "$new/.env" ]; then
    cp "$new/.env.example" "$new/.env"
    first=1
  fi
  [ -f "$new/storage/app/database.sqlite" ] || touch "$new/storage/app/database.sqlite"

  rm -rf "${old:?}.old"
  if [ -d "$old" ]; then mv "$old" "$old.old"; fi
  mv "$new" "$old"
  rm -rf "${old:?}.old"

  local env="$old/.env"
  set_env "$env" APP_ENV production
  set_env "$env" APP_DEBUG false
  set_env "$env" APP_URL "http://localhost:${PORT}"
  set_env "$env" LOG_LEVEL warning
  set_env "$env" DB_CONNECTION sqlite
  set_env "$env" DB_DATABASE "\"$old/storage/app/database.sqlite\""
  if [ "$first" = "1" ] || ! grep -q '^APP_KEY=base64:' "$env"; then
    ( cd "$old" && "$PHP_BINARY" artisan key:generate --force --no-interaction >/dev/null )
  fi
  chmod 600 "$env"

  printf 'PORT=%s\nLISTEN=%s\n' "$PORT" "$listen" > "$EASYIT_HOME/settings"
  write_control_script
  mkdir -p "$HOME/.local/bin"
  ln -sf "$EASYIT_HOME/easyit-ai" "$HOME/.local/bin/easyit-ai"

  # Start on sign-in (Linux with systemd) and a menu entry (Linux desktops).
  if [ "$(uname -s)" = "Linux" ] && command -v systemctl >/dev/null 2>&1 && systemctl --user show-environment >/dev/null 2>&1; then
    mkdir -p "$HOME/.config/systemd/user"
    cat > "$HOME/.config/systemd/user/easyit-ai.service" <<UNIT
[Unit]
Description=EasyIT AI Workspace

[Service]
ExecStart=$EASYIT_HOME/easyit-ai run
Restart=on-failure

[Install]
WantedBy=default.target
UNIT
    systemctl --user daemon-reload
    systemctl --user enable easyit-ai >/dev/null 2>&1 || true
  fi
  if [ "$(uname -s)" = "Linux" ] && [ -d "$HOME/.local/share" ]; then
    mkdir -p "$HOME/.local/share/applications"
    cat > "$HOME/.local/share/applications/easyit-ai-workspace.desktop" <<DESK
[Desktop Entry]
Type=Application
Name=EasyIT AI Workspace
Comment=Your AI chat workspace
Exec=$EASYIT_HOME/easyit-ai open
Icon=$EASYIT_HOME/app/public/favicon.ico
Terminal=false
Categories=Office;Utility;
DESK
  fi

  say "Starting EasyIT AI Workspace"
  "$EASYIT_HOME/easyit-ai" start || fail "It did not start. See the logs with: $EASYIT_HOME/easyit-ai logs"
  say "Ready: http://localhost:${PORT}"
  echo "    The first account you create becomes the owner."
  echo "    Control it with: easyit-ai start | stop | status | update | uninstall"
  case ":$PATH:" in *":$HOME/.local/bin:"*) ;; *) echo "    (or $EASYIT_HOME/easyit-ai if the easyit-ai command is not found)";; esac
  if ! curl -fs http://127.0.0.1:11434/api/tags >/dev/null 2>&1; then
    echo "    For free local AI, install Ollama from https://ollama.com (the setup page finds it)."
  fi
  open_browser "http://localhost:${PORT}"
  exit 0
}

# ---------------------------------------------------------------- Which way

if [ "${EASYIT_NATIVE:-0}" = "1" ]; then
  install_native
fi
if [ "${EASYIT_DOCKER:-0}" != "1" ] && [ -d "$EASYIT_HOME/app/storage" ]; then
  say "Found the no-Docker install in ${EASYIT_HOME}: updating it"
  install_native
fi

# Docker Desktop on a Mac: find its docker command and start the app if it is not running yet.
if [ "$(uname -s)" = "Darwin" ] && [ -d /Applications/Docker.app ]; then
  command -v docker >/dev/null 2>&1 || PATH="$PATH:/Applications/Docker.app/Contents/Resources/bin"
  if ! docker info >/dev/null 2>&1; then
    say "Starting Docker Desktop (the first start can take a few minutes)"
    open -a Docker >/dev/null 2>&1 || true
    for _ in $(seq 1 90); do docker info >/dev/null 2>&1 && break; sleep 2; done
  fi
fi

if command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1; then
  install_docker
fi

if [ "${EASYIT_DOCKER:-0}" = "1" ]; then
  command -v docker >/dev/null 2>&1 || fail "Docker is not installed. Install it, then run this again."
  fail "Docker is installed but not running (or needs sudo). Start Docker, then run this again."
fi

if command -v docker >/dev/null 2>&1; then
  echo "Docker is installed but not running (or needs sudo)."
  if [ "$(uname -s)" = "Darwin" ]; then
    echo "If Docker Desktop is starting for the first time, accept its terms in its window."
  else
    echo "To start it: sudo systemctl start docker   (and to use it without sudo: sudo usermod -aG docker \$USER, then sign out and in)"
  fi
  echo "You can start Docker and run this again, or install without Docker now."
  ask "Install without Docker? [y/N]" n || fail "Start Docker, then run this again."
else
  echo "Docker is not installed. That is fine: EasyIT AI Workspace can run without it."
  echo "It will download one small program (FrankenPHP, with PHP built in) and the app"
  echo "into ${EASYIT_HOME}. Nothing else on this computer changes."
  if ! ask "Install without Docker? [Y/n]" y; then
    case "$(uname -s)" in
      Darwin) fail "Install Docker Desktop from https://www.docker.com/products/docker-desktop/ , start it, then run this again." ;;
      *) fail "Install Docker (for Ubuntu: https://docs.docker.com/engine/install/ubuntu/ ), then run this again." ;;
    esac
  fi
fi
install_native
