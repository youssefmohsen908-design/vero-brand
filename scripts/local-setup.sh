#!/usr/bin/env bash
# One-command LOCAL setup on Linux (tested target: Fedora). Safe to re-run.
#   ./scripts/local-setup.sh
# Does: checks tools -> creates .env (local, no Redis) -> creates the PostgreSQL role + databases (vero_store, vero_test)
#       -> composer/npm install -> key -> migrate + demo data -> build assets -> optional admin account.
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT="$PWD"   # repository root: .env lives here; backend/ = Laravel, frontend/ = Vite

say() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
die() { printf '\033[31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

say "Checking tools"
for c in php composer node npm psql openssl; do command -v "$c" >/dev/null || die "'$c' is missing. Fedora: sudo dnf install -y php-cli composer nodejs npm postgresql postgresql-server postgresql-contrib openssl"; done
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || die "PHP 8.3+ is required (found $(php -r 'echo PHP_VERSION;'))."
missing=""; for e in pdo_pgsql mbstring intl gd bcmath zip xml curl; do php -m | grep -qix "$e" || missing="$missing $e"; done
[ -z "$missing" ] || die "Missing PHP extensions:$missing  (Fedora: sudo dnf install -y php-pgsql php-mbstring php-intl php-gd php-bcmath php-zip php-xml php-curl)"
pg_isready -q -h 127.0.0.1 -p 5432 || die "PostgreSQL is not running. Run:  sudo systemctl enable --now postgresql   (first time: sudo postgresql-setup --initdb)"

say "Preparing .env"
if [ ! -f .env ]; then
  cp .env.local.example .env
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 16)|" .env
  echo "Created .env with a random database password."
else
  echo ".env already exists: keeping it."
fi
getenv() { grep -E "^$1=" "$ROOT/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_NAME="$(getenv DB_DATABASE)"; DB_USER="$(getenv DB_USERNAME)"; DB_PASS="$(getenv DB_PASSWORD)"
[ -n "$DB_PASS" ] && [ "$DB_PASS" != "__SET_BY_SETUP__" ] || die "Set DB_PASSWORD in .env first."

say "Creating the PostgreSQL role and databases (asks for your sudo password)"
psql_admin() { sudo -u postgres psql -v ON_ERROR_STOP=1 -qAt "$@"; }
if [ "$(psql_admin -c "select 1 from pg_roles where rolname='$DB_USER'")" = "1" ]; then
  psql_admin -c "alter role \"$DB_USER\" with login password '$DB_PASS'"
else
  psql_admin -c "create role \"$DB_USER\" with login password '$DB_PASS'"
fi
for db in "$DB_NAME" vero_test; do   # vero_test is used by php artisan test
  [ "$(psql_admin -c "select 1 from pg_database where datname='$db'")" = "1" ] || psql_admin -c "create database \"$db\" owner \"$DB_USER\""
done
if ! PGPASSWORD="$DB_PASS" psql -h 127.0.0.1 -U "$DB_USER" -d "$DB_NAME" -qAt -c 'select 1' >/dev/null 2>&1; then
  die "Cannot log in over 127.0.0.1 (Fedora defaults to 'ident'). Fix and re-run:
  sudo sed -i 's/ident\$/scram-sha-256/' /var/lib/pgsql/data/pg_hba.conf && sudo systemctl restart postgresql"
fi

say "Installing PHP and JS dependencies"
(cd backend && composer install --no-interaction)
(cd frontend && npm ci)

say "Application setup"
cd backend
mkdir -p storage/app/public storage/app/private/receipts storage/framework/{cache/data,sessions,views,testing} storage/logs bootstrap/cache
[ -n "$(getenv APP_KEY)" ] || php artisan key:generate --force
php artisan config:clear
php artisan migrate --seed --force
(cd ../frontend && npm run build)
php artisan storage:link >/dev/null 2>&1 || true

say "Admin account"
if [ -t 0 ]; then
  read -r -p "Create an admin account now? [y/N] " yn
  if [[ "$yn" =~ ^[Yy]$ ]]; then
    read -r -p "Admin phone (e.g. 01000000000): " phone
    read -r -p "Admin name [Vero Admin]: " name
    read -r -p "Admin email: " email
    php artisan vero:create-admin "$phone" --name="${name:-Vero Admin}" --email="$email"
  fi
fi

cat <<MSG

Done. Next:
  ./scripts/local-run.sh     start the site  ->  http://127.0.0.1:8000   (admin: /admin/login)
  ./scripts/local-test.sh    automated tests + smoke + security checks
  (no admin yet?)  (cd backend && php artisan vero:create-admin 01000000000 --name="Vero Admin" --email=you@example.com)
MSG
