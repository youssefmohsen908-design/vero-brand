#!/usr/bin/env bash
# Local verification: automated tests, route/migration checks, and a live smoke + security check against a temporary server.
#   ./scripts/local-test.sh          (needs ./scripts/local-setup.sh done once)
set -uo pipefail
cd "$(dirname "$0")/.."
ROOT="$PWD"; cd backend
[ -f ../.env ] && [ -d vendor ] || { echo "Run ./scripts/local-setup.sh first." >&2; exit 1; }
fail=0; ok()  { printf '  \033[32mPASS\033[0m %s\n' "$*"; }; bad() { printf '  \033[31mFAIL\033[0m %s\n' "$*"; fail=1; }
step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }

step "1/4 Automated tests (PHPUnit, database vero_test)"
php artisan test && ok "all tests passed" || bad "tests failed (see above)"

step "2/4 Routes and migrations"
php artisan route:list >/dev/null 2>&1 && ok "routes load" || bad "route:list failed"
pending="$(php artisan migrate:status 2>/dev/null | grep -c 'Pending' || true)"
[ "$pending" = "0" ] && ok "no pending migrations" || bad "$pending pending migrations (run: php artisan migrate)"

step "3/4 Live smoke test (temporary server on :8765)"
php artisan serve --host=127.0.0.1 --port=8765 >/dev/null 2>&1 & S=$!
trap 'kill "$S" 2>/dev/null' EXIT
for _ in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:8765/up" && break; sleep 0.5; done
code() { curl -s -o /dev/null -m 10 -w '%{http_code}' "http://127.0.0.1:8765$1"; }
for p in / /shop /login /register /admin/login /up; do c="$(code "$p")"; [ "$c" = "200" ] && ok "GET $p -> 200" || bad "GET $p -> $c (expected 200)"; done

step "4/4 Security checks"
c="$(code /admin)"; case "$c" in 301|302|401|403|404) ok "/admin without login -> $c (not open)";; *) bad "/admin without login -> $c (must not be 200)";; esac
for p in /.env /.git/config /composer.json /storage/logs/laravel.log; do c="$(code "$p")"; [ "$c" != "200" ] && ok "GET $p -> $c (not exposed)" || bad "GET $p -> 200 (EXPOSED)"; done
h="$(curl -s -D - -o /dev/null "http://127.0.0.1:8765/login")"
for hd in x-content-type-options x-frame-options content-security-policy referrer-policy; do echo "$h" | grep -qi "^$hd:" && ok "header $hd present" || bad "header $hd missing"; done
grep -qE '^APP_DEBUG=true' "$ROOT/.env" && echo "  NOTE: APP_DEBUG=true is for local use only; production must be false (.env.example already is)."

echo; [ "$fail" = 0 ] && echo "ALL CHECKS PASSED" || { echo "SOME CHECKS FAILED"; exit 1; }
