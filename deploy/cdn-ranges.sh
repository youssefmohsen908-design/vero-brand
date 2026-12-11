#!/usr/bin/env bash
# Prints the address ranges of a CDN so the app can tell real visitors from the CDN itself.
#   deploy/cdn-ranges.sh cloudflare            -> lines for .env (Docker / Caddy)
#   deploy/cdn-ranges.sh cloudflare --nginx    -> `set_real_ip_from` lines for deploy/nginx.conf.example (non-Docker)
# Run it on a machine with internet access. Cloudflare changes its ranges now and then: re-run it every few months
# (or from cron) and compare. Other CDNs / load balancers: put THEIR ranges in CDN_TRUSTED_PROXIES yourself.
set -euo pipefail
CDN="${1:-}"; MODE="${2:-env}"
[ "$CDN" = "cloudflare" ] || { echo "Usage: $0 cloudflare [--nginx]" >&2; exit 1; }
RANGES="$(curl -fsS --max-time 15 https://www.cloudflare.com/ips-v4; echo; curl -fsS --max-time 15 https://www.cloudflare.com/ips-v6)"
RANGES="$(printf '%s\n' "$RANGES" | tr -d '\r' | grep -E '^[0-9a-fA-F:.]+/[0-9]+$' || true)"
[ -n "$RANGES" ] || { echo "Could not download the Cloudflare ranges." >&2; exit 1; }
if [ "$MODE" = "--nginx" ]; then
  printf '%s\n' "$RANGES" | sed 's/^/set_real_ip_from /; s/$/;/'
  echo "real_ip_header CF-Connecting-IP;"
else
  echo "CDN_TRUSTED_PROXIES=\"$(printf '%s' "$RANGES" | tr '\n' ' ' | sed 's/ $//')\""
  echo "CLIENT_IP_HEADERS=CF-Connecting-IP"
fi
