#!/usr/bin/env bash
# Restore DRILL: proves a backup can actually be restored, without touching the live database.
# Decrypts a backup made by backup.sh, restores it into a throw-away PostgreSQL container, prints row counts and how long it took
# (that time is your real RTO for a "database lost" incident). Run it monthly and after changing backup.sh. Needs: docker, gpg, tar.
#   Usage: deploy/restore-drill.sh /var/backups/vero/vero-YYYYMMDD-HHMMSS.tar.gpg
#   Optional: PASS_FILE=/etc/vero-backup.pass  PG_IMAGE=postgres:16-alpine  MIN_ORDERS=1 (fail if the restored orders table has fewer rows)
set -euo pipefail
umask 077
FILE="${1:?Usage: restore-drill.sh <backup.tar.gpg>}"
PASS_FILE="${PASS_FILE:-/etc/vero-backup.pass}"
PG_IMAGE="${PG_IMAGE:-postgres:16-alpine}"
MIN_ORDERS="${MIN_ORDERS:-0}"
NAME="vero-restore-drill-$$"
WORK="$(mktemp -d)"
cleanup() { docker rm -f "$NAME" >/dev/null 2>&1 || true; rm -rf "$WORK"; }
trap cleanup EXIT

start=$(date +%s)
[ -f "$FILE.sha256" ] && ( cd "$(dirname "$FILE")" && sha256sum -c "$(basename "$FILE").sha256" )
gpg --batch --pinentry-mode loopback --passphrase-file "$PASS_FILE" -d "$FILE" | tar -C "$WORK" -xf -
[ -s "$WORK/database.dump" ] || { echo "FAIL: backup has no database.dump" >&2; exit 1; }
tar -tzf "$WORK/storage.tar.gz" >/dev/null || { echo "FAIL: storage.tar.gz is corrupt" >&2; exit 1; }

docker run -d --name "$NAME" -e POSTGRES_PASSWORD=drill -e POSTGRES_DB=drill "$PG_IMAGE" >/dev/null
for _ in $(seq 1 60); do docker exec "$NAME" pg_isready -U postgres -d drill >/dev/null 2>&1 && break; sleep 1; done
docker cp "$WORK/database.dump" "$NAME:/tmp/database.dump"
docker exec "$NAME" pg_restore --no-owner -U postgres -d drill /tmp/database.dump

q() { docker exec "$NAME" psql -U postgres -d drill -At -c "$1"; }
echo "--- restored row counts ---"
for t in users products orders order_items; do
  if [ "$(q "select to_regclass('public.$t') is not null")" = "t" ]; then printf '%-12s %s\n' "$t" "$(q "select count(*) from $t")"; else echo "$t   (table missing)"; fi
done
orders="$(q "select count(*) from orders" 2>/dev/null || echo 0)"
[ "$orders" -ge "$MIN_ORDERS" ] || { echo "FAIL: orders=$orders < MIN_ORDERS=$MIN_ORDERS" >&2; exit 1; }
echo "latest order: $(q "select max(created_at) from orders" 2>/dev/null || echo n/a)   <- compare with 'now': this is your data loss (RPO) if the live DB died today"
echo "OK: backup restored in $(( $(date +%s) - start )) s (this is the restore time for a database-lost incident)"
