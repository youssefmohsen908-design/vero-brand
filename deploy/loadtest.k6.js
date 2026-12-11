// Load test for Vero. Run it against a STAGING copy that has the same size/config as production, NEVER production,
// and never against the live Paymob gateway (this script only does GET requests: no login, no cart, no checkout).
//
//   k6 run -e BASE=https://staging.example.com -e TARGET_RPS=200 deploy/loadtest.k6.js
//   deploy/benchmark.sh runs it step by step and writes a report (docs/benchmarks/).
//
// It drives a fixed REQUEST RATE (arrival-rate executor), not a number of "users". That is what makes the result
// comparable: "the site answered 200 req/s with p95 = X ms" means something; "2000 VUs" does not.
// Product ids are read from /sitemap.xml, so the test works on any catalogue.
import http from 'k6/http';
import { check } from 'k6';

const BASE = (__ENV.BASE || 'http://localhost').replace(/\/$/, '');
const TARGET = parseInt(__ENV.TARGET_RPS || '50', 10);   // requests per second to hold
const HOLD = __ENV.HOLD || '3m';                           // time at TARGET_RPS
const WARM = __ENV.WARMUP || '30s';                        // ramp-up, excluded from judgement by the report script
const P95 = parseInt(__ENV.P95_MS || '800', 10);           // service goal, change to your own
const P99 = parseInt(__ENV.P99_MS || '2000', 10);

export const options = {
  scenarios: {
    browse: {
      executor: 'ramping-arrival-rate',
      startRate: 1,
      timeUnit: '1s',
      preAllocatedVUs: Math.max(50, TARGET),
      maxVUs: Math.max(200, TARGET * 10),
      stages: [
        { target: TARGET, duration: WARM },
        { target: TARGET, duration: HOLD },
        { target: 0, duration: '10s' },
      ],
    },
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: [`p(95)<${P95}`, `p(99)<${P99}`],
    // If k6 could not start requests fast enough, the SERVER was too slow (VUs were all busy waiting).
    dropped_iterations: ['count==0'],
  },
};

export function setup() {
  const sm = http.get(`${BASE}/sitemap.xml`);
  const ids = [...new Set([...(sm.body || '').matchAll(/\/product\/(\d+)/g)].map((m) => m[1]))].slice(0, 200);
  const cats = [...new Set([...(sm.body || '').matchAll(/\/shop\/([a-z0-9-]+)/g)].map((m) => m[1]))].slice(0, 20);
  if (ids.length === 0) {
    throw new Error('No products found in /sitemap.xml: seed the staging database first (php artisan db:seed --force).');
  }
  return { ids, cats };
}

const pick = (a) => a[Math.floor(Math.random() * a.length)];
const WORDS = ['shirt', 'linen', 'cotton', 'black', 'white', 'polo'];

// Traffic mix of a clothing store (edit to match your analytics): home 30%, shop 20%, category 15%, product 25%, search 10%.
export default function (data) {
  const r = Math.random();
  let res;
  if (r < 0.30) res = http.get(`${BASE}/`, { tags: { page: 'home' } });
  else if (r < 0.50) res = http.get(`${BASE}/shop`, { tags: { page: 'shop' } });
  else if (r < 0.65 && data.cats.length) res = http.get(`${BASE}/shop/${pick(data.cats)}`, { tags: { page: 'category' } });
  else if (r < 0.90) res = http.get(`${BASE}/product/${pick(data.ids)}`, { tags: { page: 'product' } });
  else res = http.get(`${BASE}/shop?q=${pick(WORDS)}`, { tags: { page: 'search' } });
  check(res, { 'status 200': (x) => x.status === 200 });
}

export function handleSummary(data) {
  return { [__ENV.OUT || 'benchmark-summary.json']: JSON.stringify(data) };
}
