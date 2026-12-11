#!/usr/bin/env bash
# Failover DRILL for the Docker stack: stops one service while a request loop runs, then reports how many requests failed and how
# long the site took to recover. Run on STAGING (never on production at peak). It tells you facts instead of assumptions:
#   deploy/failover-drill.sh app      # one PHP replica (needs --scale app=2 or more: expect ZERO failures)
#   deploy/failover-drill.sh web      # one nginx replica (needs --scale web=2)
#   deploy/failover-drill.sh redis-cache   # cache Redis: pages must keep working (slower), no errors
#   deploy/failover-drill.sh redis    # state Redis: sessions/queue are down -> expect errors; measures recovery time
#   deploy/failover-drill.sh postgres # database: expect errors; measures recovery time
# Usage: BASE=https://staging.example.com [DOWN_SECONDS=20] [PATHS="/ /shop"] [COMPOSE="docker compose -f docker-compose.yml -f docker-compose.scale.yml"] deploy/failover-drill.sh <service>
set -uo pipefail
SERVICE="${1:?Usage: failover-drill.sh <app|web|redis|redis-cache|postgres|pgbouncer|fpm-lb>}"
BASE="${BASE:?Set BASE, e.g. https://staging.example.com}"
DOWN="${DOWN_SECONDS:-20}"
PATHS=(${PATHS:-/ /up})
COMPOSE="${COMPOSE:-docker compose}"
LOG="$(mktemp)"; trap 'kill "$LOOP" 2>/dev/null; rm -f "$LOG"' EXIT

( while :; do
    for p in "${PATHS[@]}"; do
      printf '%s %s %s\n' "$(date +%s.%N)" "$p" "$(curl -s -o /dev/null -m 5 -w '%{http_code}' "$BASE$p" || echo 000)"
    done; sleep 0.2
  done ) > "$LOG" &
LOOP=$!
sleep 5
echo "[$(date +%T)] baseline: $(awk '{c[$3]++} END{for(k in c) printf "%s=%d ",k,c[k]}' "$LOG")"

# Stop ONE container of the service (for replicated services this is a single replica), keep it stopped DOWN seconds.
CID="$($COMPOSE ps -q "$SERVICE" | head -n1)"
[ -n "$CID" ] || { echo "No running container for service '$SERVICE'" >&2; exit 1; }
T0=$(date +%s.%N)
echo "[$(date +%T)] stopping $SERVICE ($(docker inspect -f '{{.Name}}' "$CID"))"
docker stop -t 1 "$CID" >/dev/null
sleep "$DOWN"
echo "[$(date +%T)] starting it again"
docker start "$CID" >/dev/null
sleep 30   # observe recovery
kill "$LOOP"; wait "$LOOP" 2>/dev/null

awk -v t0="$T0" '
  $1>=t0 { n++; if ($3 ~ /^[23]/) ok++; else { bad++; if (!first) first=$1; last=$1 } }
  END {
    printf "requests during/after the drill: %d   ok: %d   failed: %d\n", n, ok, bad
    if (bad) printf "failures from +%.1fs to +%.1fs after the stop (last failure = recovery point)\n", first-t0, last-t0
    else print "no failed request: the stack absorbed this failure"
  }' "$LOG"
