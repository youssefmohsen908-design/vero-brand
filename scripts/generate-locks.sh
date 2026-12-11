#!/usr/bin/env bash
# Generates composer.lock and package-lock.json using Docker only (no PHP/Node/Composer needed on your machine).
# Run once from the project root, then commit both files:   bash scripts/generate-locks.sh
set -euo pipefail
cd "$(dirname "$0")/.."
command -v docker >/dev/null || { echo "Docker is required (or run: composer update && npm install)" >&2; exit 1; }

echo "==> composer.lock"
docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$PWD/backend":/app -w /app composer:2 \
  update --no-install --no-scripts --no-interaction --ignore-platform-reqs

echo "==> package-lock.json"
docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD/frontend":/app -w /app node:22-alpine \
  npm install --package-lock-only --ignore-scripts --no-audit --no-fund

test -s backend/composer.lock && test -s frontend/package-lock.json
echo "Done. Now: git add backend/composer.lock frontend/package-lock.json && git commit -m 'Add lock files' && git push"
