#!/usr/bin/env bash
# Restore an encrypted backup made by backup.sh.   Usage: restore.sh /var/backups/vero/vero-YYYYMMDD-HHMMSS.tar.gpg
# WARNING: replaces the current database contents and uploads. Test on a spare server first.
set -euo pipefail
umask 077
FILE="${1:?Usage: restore.sh <backup.tar.gpg>}"
APP_ROOT="${APP_ROOT:-/var/www/vero-store}"
PASS_FILE="${PASS_FILE:-/etc/vero-backup.pass}"
ENV_FILE="$APP_ROOT/shared/.env"
getenv() { grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

[ -f "$FILE.sha256" ] && ( cd "$(dirname "$FILE")" && sha256sum -c "$(basename "$FILE").sha256" )
read -r -p "This overwrites the live database and uploads. Type RESTORE to continue: " ok
[ "$ok" = "RESTORE" ] || { echo "Cancelled."; exit 1; }

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
gpg --batch --pinentry-mode loopback --passphrase-file "$PASS_FILE" -d "$FILE" | tar -C "$WORK" -xf -
PGPASSWORD="$(getenv DB_PASSWORD)" pg_restore --clean --if-exists --no-owner \
  -h "$(getenv DB_HOST)" -p "$(getenv DB_PORT)" -U "$(getenv DB_USERNAME)" -d "$(getenv DB_DATABASE)" "$WORK/database.dump"
tar -C "$APP_ROOT/shared" -xzf "$WORK/storage.tar.gz"
echo "Restored. The .env from the backup is at: $WORK/env.backup (copied to /tmp/env.restored, review it manually)"
cp "$WORK/env.backup" /tmp/env.restored && chmod 600 /tmp/env.restored
