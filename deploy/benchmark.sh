#!/usr/bin/env bash
# Measures the REAL capacity of one specific deployment and writes a Markdown report to docs/benchmarks/.
# Needs: k6, jq. Run it from a machine OTHER than the server under test (same region), against STAGING.
#
#   BASE=https://staging.example.com LABEL=4vcpu-8gb-1app deploy/benchmark.sh
#   STEPS="25 50 100 200 400" HOLD=3m BASE=... LABEL=... deploy/benchmark.sh
#
# IMPORTANT: add THIS machine's public IP to VERO_RATE_LIMIT_ALLOW_IPS (.env) and docker/rate-limit-allowlist.conf on staging,
# otherwise you measure the per-IP rate limits instead of the server (docs/RATE-LIMITING.md).
#
# Optional, on the SERVER while the test runs (copy the output into the report):
#   docker stats --no-stream ; docker compose logs app | grep -c "max_children"
set -euo pipefail
command -v k6 >/dev/null || { echo "k6 is required: https://k6.io/docs/get-started/installation/" >&2; exit 1; }
command -v jq >/dev/null || { echo "jq is required" >&2; exit 1; }
: "${BASE:?Set BASE=https://staging-host (never production)}"
: "${LABEL:?Set LABEL=<short server description, e.g. 4vcpu-8gb-1app>}"
case "$BASE" in *localhost*|*127.0.0.1*) echo "NOTE: testing localhost measures your laptop, not your server." >&2 ;; esac

STEPS="${STEPS:-25 50 100 200 400}"
HOLD="${HOLD:-3m}"
DIR="$(cd "$(dirname "$0")/.." && pwd)/docs/benchmarks"
mkdir -p "$DIR"
STAMP="$(date +%Y-%m-%d)"
REPORT="$DIR/$STAMP-$LABEL.md"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT

{
  echo "# Benchmark $STAMP - $LABEL"
  echo
  echo "- Target: \`$BASE\`  (k6 $(k6 version | head -n1))"
  echo "- Load generator: $(uname -sr), $(nproc) CPU"
  echo "- Hold time per step: $HOLD, warm-up 30s; traffic mix in deploy/loadtest.k6.js"
  echo "- Server description (fill in): CPU / RAM / disk, app replicas, FPM_MAX_CHILDREN, Postgres and Redis location, CDN on/off"
  echo "- Git commit: $(git -C "$DIR/.." rev-parse --short HEAD 2>/dev/null || echo unknown)"
  echo
  echo "| Target req/s | Achieved req/s | p50 ms | p95 ms | p99 ms | Errors % | Dropped iterations | Verdict |"
  echo "|---:|---:|---:|---:|---:|---:|---:|:--|"
} > "$REPORT"

LAST_OK=0
for rps in $STEPS; do
  echo ">>> step: $rps req/s for $HOLD"
  OUT="$TMP/step-$rps.json"
  set +e
  k6 run --quiet -e BASE="$BASE" -e TARGET_RPS="$rps" -e HOLD="$HOLD" -e OUT="$OUT" "$(dirname "$0")/loadtest.k6.js"
  rc=$?
  set -e
  [ -s "$OUT" ] || { echo "| $rps | - | - | - | - | - | - | k6 failed to run |" >> "$REPORT"; break; }
  jq -r --arg rps "$rps" --argjson rc "$rc" '
    .metrics as $m |
    ($m.http_reqs.values.rate // 0) as $rate |
    ($m.http_req_duration.values.med // 0) as $p50 |
    ($m.http_req_duration.values["p(95)"] // 0) as $p95 |
    ($m.http_req_duration.values["p(99)"] // 0) as $p99 |
    (($m.http_req_failed.values.rate // 0) * 100) as $err |
    ($m.dropped_iterations.values.count // 0) as $drop |
    "| \($rps) | \($rate*10|round/10) | \($p50|round) | \($p95|round) | \($p99|round) | \($err*100|round/100) | \($drop) | \(if $rc == 0 then "PASS" else "FAIL (threshold)" end) |"
  ' "$OUT" >> "$REPORT"
  if [ "$rc" -eq 0 ]; then LAST_OK="$rps"; else echo "Thresholds failed at $rps req/s: stopping the ramp."; break; fi
done

{
  echo
  echo "**Highest step that met the goals (p95 < ${P95_MS:-800} ms, p99 < ${P99_MS:-2000} ms, errors < 1%, nothing dropped): ${LAST_OK} req/s** on this server, for this traffic mix."
  echo
  echo "## Server-side observations (fill in from the server during the run)"
  echo "- CPU / RAM peak (\`docker stats\`):"
  echo "- \`pm.max_children\` reached messages in the app log:"
  echo "- Postgres connections / slow queries (log_min_duration_statement=500):"
  echo "- Redis memory:"
  echo "- First bottleneck seen:"
  echo
  echo "## Sizing"
  echo "workers needed = peak req/s x average PHP time per request (s) / 0.6 (target utilisation). Measure the average time with the app log, not a guess."
} >> "$REPORT"

echo "Report written: $REPORT"
