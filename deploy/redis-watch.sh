#!/usr/bin/env bash
# Memory alarm for the STATE Redis (sessions + queue). It runs with noeviction, so when it fills up writes fail and logins/checkout break.
# Alert at 70% so you can raise REDIS_MAXMEMORY or find the leak (e.g. a stuck queue) BEFORE that. Cron every 5 min:
#   */5 * * * * cd /var/www/vero-store && ALERT_WEBHOOK=https://... deploy/redis-watch.sh
# Optional: COMPOSE="docker compose", SERVICE=redis, WARN_PCT=70, ALERT_EMAIL, ALERT_WEBHOOK (JSON {"text": "..."}).
set -uo pipefail
COMPOSE="${COMPOSE:-docker compose}"; SERVICE="${SERVICE:-redis}"; WARN="${WARN_PCT:-70}"
info="$($COMPOSE exec -T "$SERVICE" sh -c 'redis-cli -a "$REDIS_PASSWORD" --no-auth-warning info memory' 2>/dev/null | tr -d '\r')" || info=""
used="$(printf '%s\n' "$info" | awk -F: '$1=="used_memory"{print $2}')"
max="$(printf '%s\n' "$info" | awk -F: '$1=="maxmemory"{print $2}')"
if [ -z "$used" ] || [ -z "${max:-}" ] || [ "$max" = "0" ]; then msg="Vero Redis check FAILED: cannot read memory info from service '$SERVICE'"
else
  pct=$(( used * 100 / max ))
  [ "$pct" -lt "$WARN" ] && exit 0
  msg="Vero Redis '$SERVICE' memory at ${pct}% of maxmemory (noeviction: at 100% sessions/queue writes FAIL)"
fi
echo "$msg"
[ -n "${ALERT_EMAIL:-}" ] && command -v mail >/dev/null && echo "$msg" | mail -s "Vero Redis alert" "$ALERT_EMAIL"
[ -n "${ALERT_WEBHOOK:-}" ] && curl -s -m 10 -H 'Content-Type: application/json' -d "{\"text\":\"$msg\"}" "$ALERT_WEBHOOK" >/dev/null
exit 0
