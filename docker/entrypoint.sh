#!/bin/sh
# Container entrypoint for the Vero app image.
#   php-fpm (default) : waits for the database, migrates, caches config/routes/views, starts PHP-FPM
#   anything else     : (queue worker, scheduler, artisan ...) runs as www-data after the database is reachable
set -eu
cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
  echo "APP_KEY is not set. Generate one with:  echo \"APP_KEY=base64:\$(openssl rand -base64 32)\"  and put it in .env" >&2
  exit 1
fi

# Wait for PostgreSQL (up to ~2 minutes).
tries=0
until php -r '
  try {
    new PDO("pgsql:host=" . getenv("DB_HOST") . ";port=" . (getenv("DB_PORT") ?: "5432") . ";dbname=" . getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]);
  } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
  tries=$((tries + 1))
  if [ "$tries" -ge 60 ]; then echo "Database is not reachable (DB_HOST=${DB_HOST:-?}). Giving up." >&2; exit 1; fi
  sleep 2
done

# Several servers cannot share Docker volumes. VERO_REQUIRE_OBJECT_STORAGE=true refuses to start on local disks.
if [ "${VERO_REQUIRE_OBJECT_STORAGE:-false}" = "true" ]; then
  case "${MEDIA_DISK:-public}:${RECEIPTS_DISK:-private}" in
    s3-public:s3-private) ;;
    *) echo "VERO_REQUIRE_OBJECT_STORAGE=true needs MEDIA_DISK=s3-public and RECEIPTS_DISK=s3-private (see docs/STORAGE.md)." >&2; exit 1 ;;
  esac
fi

# Volumes are mounted root-owned on first start.
mkdir -p storage/app/public storage/app/private/receipts storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache

if [ "${1:-php-fpm}" = "php-fpm" ]; then
  # Size the PHP-FPM pool from the environment (about 50 MB RAM per worker), e.g. FPM_MAX_CHILDREN=40.
  case "${FPM_MAX_CHILDREN:-}" in ''|*[!0-9]*) ;; *)
    if [ "$FPM_MAX_CHILDREN" -ge 8 ]; then
      m="$FPM_MAX_CHILDREN"
      sed -i -E "s/^pm\.max_children = .*/pm.max_children = ${m}/; s/^pm\.start_servers = .*/pm.start_servers = $((m / 3))/; s/^pm\.min_spare_servers = .*/pm.min_spare_servers = $((m / 4))/; s/^pm\.max_spare_servers = .*/pm.max_spare_servers = $((m / 2))/" /usr/local/etc/php-fpm.d/zz-vero.conf
    fi
  ;; esac
  rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php bootstrap/cache/events.php   # (re)built below from the current environment
  if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    su-exec www-data php artisan migrate --force
  fi
  su-exec www-data php artisan storage:link --force >/dev/null 2>&1 || true
  su-exec www-data php artisan config:cache
  su-exec www-data php artisan route:cache
  su-exec www-data php artisan view:cache
  su-exec www-data php artisan event:cache
  exec "$@"
fi

exec su-exec www-data "$@"
