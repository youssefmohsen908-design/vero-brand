#!/usr/bin/env bash
# Uptime check: calls /up and alerts when the site is down. Run every 5 minutes from cron.
#   */5 * * * * HEALTH_URL=https://your-domain.example/up ALERT_EMAIL=you@example.com /var/www/vero-store/current/deploy/healthcheck.sh
# Optional: ALERT_WEBHOOK=<Slack/Discord/Telegram-compatible URL that accepts a JSON {"text": "..."} body>.
# Also consider a free external monitor (UptimeRobot, Better Stack) pointed at the same /up URL.
set -uo pipefail
URL="${HEALTH_URL:?Set HEALTH_URL, e.g. https://your-domain.example/up}"
STATE="${STATE_FILE:-/tmp/vero-health.state}"

code="$(curl -s -o /dev/null -m 10 -w '%{http_code}' "$URL" || echo 000)"
if [ "$code" = "200" ]; then
  if [ -f "$STATE" ]; then rm -f "$STATE"; msg="Vero site is back UP ($URL)"; else exit 0; fi
else
  [ -f "$STATE" ] && exit 0          # already alerted, do not spam
  touch "$STATE"; msg="Vero site is DOWN: $URL returned HTTP $code"
fi
echo "$msg"
[ -n "${ALERT_EMAIL:-}" ] && command -v mail >/dev/null && echo "$msg" | mail -s "Vero uptime alert" "$ALERT_EMAIL"
[ -n "${ALERT_WEBHOOK:-}" ] && curl -s -m 10 -H 'Content-Type: application/json' -d "{\"text\":\"$msg\"}" "$ALERT_WEBHOOK" >/dev/null
exit 0
