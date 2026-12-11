#!/usr/bin/env bash
# Zero-downtime-ish release script. Run on the server as the deploy user.
# Layout: /var/www/vero-store/{releases/<timestamp>, current -> releases/<timestamp>, shared/.env}
set -euo pipefail

APP_ROOT=/var/www/vero-store
REPO_URL="${REPO_URL:?Set REPO_URL to your GitHub repository (SSH or HTTPS URL)}"
BRANCH="${BRANCH:-main}"
RELEASE="$APP_ROOT/releases/$(date +%Y%m%d%H%M%S)"
HEALTH_URL="${HEALTH_URL:-https://127.0.0.1/up}"   # Laravel health route (port 80 only redirects to https, so check https)
HEALTH_HOST="${HEALTH_HOST:-}"
PREVIOUS="$(readlink -f "$APP_ROOT/current" 2>/dev/null || true)"
SWITCHED=0

# A release that failed before going live is removed, never left half-built.
cleanup() { rc=$?; if [ "$rc" -ne 0 ] && [ "$SWITCHED" -eq 0 ] && [ -d "$RELEASE" ]; then echo "Deploy failed: removing incomplete release $RELEASE" >&2; rm -rf "$RELEASE"; fi; }
trap cleanup EXIT

# Take an encrypted backup first (skipped only if the backup script is not installed yet).
if [ -x "$APP_ROOT/current/deploy/backup.sh" ]; then
  echo "==> Pre-deploy backup"
  "$APP_ROOT/current/deploy/backup.sh"
fi

echo "==> Fetching $BRANCH into $RELEASE"
git clone --depth 1 --branch "$BRANCH" "$REPO_URL" "$RELEASE"
cd "$RELEASE"

echo "==> Linking shared files and writable folders"
chmod 600 "$APP_ROOT/shared/.env"
ln -sfn "$APP_ROOT/shared/.env" backend/.env          # the app reads backend/.env (repository layout: backend/ = Laravel, frontend/ = Vite)
rm -rf backend/storage
ln -sfn "$APP_ROOT/shared/storage" backend/storage
mkdir -p "$APP_ROOT/shared/storage/app/private/receipts" "$APP_ROOT/shared/storage/app/public" \
         "$APP_ROOT/shared/storage/framework/"{cache/data,sessions,views,testing} "$APP_ROOT/shared/storage/logs"

echo "==> Installing dependencies"
for f in backend/composer.lock frontend/package-lock.json; do
  [ -f "$f" ] || { echo "$f is missing from the repository. Run the 'Generate lock files' GitHub workflow (or: bash scripts/generate-locks.sh), commit the result, then deploy again." >&2; exit 1; }
done
cd "$RELEASE/backend"
composer install --no-dev --optimize-autoloader --no-interaction
# Set ALLOW_AUDIT_FAILURE=1 only for an urgent deploy when you have reviewed the advisory.
composer audit --no-dev || { [ "${ALLOW_AUDIT_FAILURE:-0}" = "1" ] || { echo "composer audit found known vulnerabilities - aborting deploy" >&2; exit 1; }; }
cd "$RELEASE/frontend"
npm ci   # fails (no silent fallback) if package-lock.json is missing or out of sync
npm audit --omit=dev --audit-level=high || { [ "${ALLOW_AUDIT_FAILURE:-0}" = "1" ] || { echo "npm audit found high-severity issues - aborting deploy" >&2; exit 1; }; }
npm run build
rm -rf node_modules
cd "$RELEASE/backend"

echo "==> Preparing Laravel"
php artisan migrate --force
php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache || true

echo "==> Switching current release"
reload_php() { sudo systemctl reload php8.3-fpm || sudo systemctl reload php-fpm || true; restart_workers; }
# The queue worker keeps old code in memory: restart it after every release / rollback.
restart_workers() { sudo systemctl restart vero-queue 2>/dev/null || true; }
ln -sfn "$RELEASE" "$APP_ROOT/current"
SWITCHED=1
reload_php

echo "==> Health check ($HEALTH_URL)"
ok=0
for i in 1 2 3 4 5 6; do
  # -k: the certificate is issued for the domain, not 127.0.0.1. Only an HTTP 200 counts as healthy.
  code="$(curl -ksS --max-time 10 -o /dev/null -w '%{http_code}' ${HEALTH_HOST:+-H "Host: $HEALTH_HOST"} "$HEALTH_URL" || true)"
  if [ "$code" = "200" ]; then ok=1; break; fi
  sleep 5
done
if [ "$ok" -ne 1 ]; then
  echo "Health check FAILED." >&2
  if [ -n "$PREVIOUS" ] && [ -d "$PREVIOUS" ]; then
    echo "Rolling back to $PREVIOUS" >&2
    ln -sfn "$PREVIOUS" "$APP_ROOT/current"
    reload_php
    echo "NOTE: database migrations of the failed release were NOT reverted; migrations must stay backward compatible." >&2
  else
    echo "No previous release to roll back to." >&2
  fi
  exit 1
fi

echo "==> Pruning old releases (keeping 5)"
ls -1dt "$APP_ROOT"/releases/*/ | tail -n +6 | xargs -r rm -rf
echo "Deploy finished: $RELEASE"
