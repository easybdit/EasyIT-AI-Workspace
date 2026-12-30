#!/usr/bin/env bash
# EasyIT AI Workspace installer for Linux and macOS.
#   curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | bash
# Run it again any time to update: your chats and files stay in the "easyit-ai" volume.
# Options (environment variables): EASYIT_PORT (default 8080), EASYIT_IMAGE, EASYIT_NAME,
#   EASYIT_WITH_OLLAMA=1 to also run Ollama in Docker (uses an NVIDIA GPU when one is found):
#   curl -fsSL https://raw.githubusercontent.com/easybdit/EasyIT-AI-Workspace/main/install.sh | EASYIT_WITH_OLLAMA=1 bash
set -euo pipefail

PORT="${EASYIT_PORT:-8080}"
IMAGE="${EASYIT_IMAGE:-ghcr.io/easybdit/easyit-ai-workspace:latest}"
NAME="${EASYIT_NAME:-easyit-ai}"
URL="http://localhost:${PORT}"

say() { printf '\033[1;35m==>\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mError:\033[0m %s\n' "$*" >&2; exit 1; }

if ! command -v docker >/dev/null 2>&1; then
  case "$(uname -s)" in
    Darwin) fail "Docker is not installed. Install Docker Desktop from https://www.docker.com/products/docker-desktop/ , start it, then run this again." ;;
    *) fail "Docker is not installed. Install it (for Ubuntu: https://docs.docker.com/engine/install/ubuntu/ ), then run this again." ;;
  esac
fi
docker info >/dev/null 2>&1 || fail "Docker is installed but not running (or needs sudo). Start Docker, then run this again."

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
    command -v open >/dev/null 2>&1 && open "$URL" >/dev/null 2>&1 || true
    command -v xdg-open >/dev/null 2>&1 && xdg-open "$URL" >/dev/null 2>&1 || true
    exit 0
  fi
  sleep 2
done
fail "It did not start in 2 minutes. See what happened with: docker logs ${NAME}"
