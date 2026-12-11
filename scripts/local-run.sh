#!/usr/bin/env bash
# Starts the site (http://127.0.0.1:8000) and the queue worker together. Ctrl+C stops both.
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] || { echo "Run ./scripts/local-setup.sh first." >&2; exit 1; }
cd backend
php artisan queue:work --tries=3 --sleep=3 >storage/logs/queue-local.log 2>&1 &
Q=$!
trap 'kill "$Q" 2>/dev/null || true' EXIT
echo "Site:  http://127.0.0.1:8000     Admin: http://127.0.0.1:8000/admin/login     (queue log: storage/logs/queue-local.log)"
php artisan serve --host=127.0.0.1 --port=8000
