#!/usr/bin/env bash
# Encrypted backup of the Vero database + uploads + .env.
# Run as the deploy user (cron example at the bottom). Needs: pg_dump, tar, gpg.
#
# One-time setup:
#   1. Create a long random passphrase and store it in a password manager AND offline:
#        openssl rand -base64 36
#      Put it in /etc/vero-backup.pass  (chmod 600, owner = deploy user). Without this
#      passphrase the backups cannot be restored, so keep a copy somewhere else.
#   2. Create the backup folder:  sudo install -d -m 700 -o "$USER" /var/backups/vero
set -euo pipefail
umask 077

APP_ROOT="${APP_ROOT:-/var/www/vero-store}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/vero}"
PASS_FILE="${PASS_FILE:-/etc/vero-backup.pass}"
KEEP_DAYS="${KEEP_DAYS:-30}"
ENV_FILE="$APP_ROOT/shared/.env"

[ -r "$PASS_FILE" ] || { echo "Missing passphrase file $PASS_FILE" >&2; exit 1; }
[ -r "$ENV_FILE" ]  || { echo "Missing $ENV_FILE" >&2; exit 1; }

# Read DB settings from .env without sourcing it (no code execution).
getenv() { grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_HOST="$(getenv DB_HOST)"; DB_PORT="$(getenv DB_PORT)"; DB_NAME="$(getenv DB_DATABASE)"
DB_USER="$(getenv DB_USERNAME)"; DB_PASS="$(getenv DB_PASSWORD)"

STAMP="$(date +%Y%m%d-%H%M%S)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$BACKUP_DIR"

PGPASSWORD="$DB_PASS" pg_dump -h "${DB_HOST:-127.0.0.1}" -p "${DB_PORT:-5432}" -U "$DB_USER" \
  --format=custom --no-owner "$DB_NAME" > "$WORK/database.dump"
[ -s "$WORK/database.dump" ] || { echo "pg_dump produced an empty file - aborting" >&2; exit 1; }
pg_restore --list "$WORK/database.dump" >/dev/null || { echo "pg_dump output is not a valid archive - aborting" >&2; exit 1; }
# NOTE: with MEDIA_DISK=s3-public / RECEIPTS_DISK=s3-private the files live in the buckets, not here: use bucket versioning + replication (docs/STORAGE.md).
tar -C "$APP_ROOT/shared" -czf "$WORK/storage.tar.gz" storage/app
cp "$ENV_FILE" "$WORK/env.backup"
( cd "$WORK" && tar -cf - database.dump storage.tar.gz env.backup ) \
  | gpg --batch --yes --pinentry-mode loopback --passphrase-file "$PASS_FILE" \
        --symmetric --cipher-algo AES256 -o "$BACKUP_DIR/vero-$STAMP.tar.gpg"

( cd "$BACKUP_DIR" && sha256sum "vero-$STAMP.tar.gpg" > "vero-$STAMP.tar.gpg.sha256" )
# Off-site copy (a backup that only lives on the same server is not a backup).
# Set OFFSITE_TARGET to an rsync/ssh destination, e.g. backup@other-host:/srv/vero-backups/
# (use a dedicated SSH key restricted to that folder), or use rclone with RCLONE_REMOTE=remote:bucket/path.
if [ -n "${OFFSITE_TARGET:-}" ]; then
  rsync -a -e "ssh -o StrictHostKeyChecking=yes" "$BACKUP_DIR/vero-$STAMP.tar.gpg" "$BACKUP_DIR/vero-$STAMP.tar.gpg.sha256" "$OFFSITE_TARGET"
elif [ -n "${RCLONE_REMOTE:-}" ]; then
  rclone copy "$BACKUP_DIR/vero-$STAMP.tar.gpg" "$RCLONE_REMOTE"
else
  echo "WARNING: no OFFSITE_TARGET / RCLONE_REMOTE set - backup exists only on this server." >&2
fi
find "$BACKUP_DIR" -name 'vero-*.tar.gpg*' -mtime +"$KEEP_DAYS" -delete
echo "Backup written: $BACKUP_DIR/vero-$STAMP.tar.gpg"

# Cron (daily 03:15):   15 3 * * * /var/www/vero-store/current/deploy/backup.sh >> /var/log/vero-backup.log 2>&1
# Also copy $BACKUP_DIR to another machine or bucket (rsync/rclone): a backup on the same server is not enough.
