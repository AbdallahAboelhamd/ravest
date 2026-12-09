// Baseline test — minimal, steady load to capture reference latency.
// Stage 1: 1 VU (clean reference). Stage 2: 3 VUs (begins to probe the 60/min/IP limit).
// 429 is reported, not treated as a hard failure.

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';
import { BASE_URL, weightedPicklist, COMMON_THRESHOLDS, RESPONSE_CALLBACK } from './config.js';

const PICKLIST = weightedPicklist();
const RATE_LIMITED = new Counter('rate_limited');
const OK = new Counter('ok_responses');

// Only 5xx / network errors count as failures; 4xx (incl. 429) are "handled".
http.setResponseCallback(RESPONSE_CALLBACK);

export const options = {
  scenarios: {
    baseline_single: {
      executor: 'ramping-vus',
      startVUs: 1,
      stages: [
        { duration: '30s', target: 1 },
        { duration: '10s', target: 1 },
      ],
      exec: 'browse',
      tags: { scenario: 'baseline' },
    },
    baseline_probe: {
      executor: 'ramping-vus',
      startVUs: 1,
      stages: [
        { duration: '20s', target: 3 },
        { duration: '20s', target: 3 },
      ],
      exec: 'browse',
      tags: { scenario: 'baseline' },
    },
  },
  thresholds: {
    ...COMMON_THRESHOLDS,
    // Heavy read endpoint gets its own (looser) latency budget.
    'http_req_duration{endpoint:/api/v1/customer/laundries}': ['p(95)<3000'],
  },
};

export function browse() {
  const ep = PICKLIST[Math.floor(Math.random() * PICKLIST.length)];
  const res = http.request(ep.method, `${BASE_URL}${ep.path}`, null, {
    headers: { Accept: 'application/json' },
    tags: { endpoint: ep.path.split('?')[0] },
  });

  check(res, {
    'handled (200/429)': () => ep.expect.includes(res.status),
  });

  if (res.status === 429) RATE_LIMITED.add(1);
  else if (res.status === 200) OK.add(1);

  sleep(1); // think time
}

export function handleSummary(data) {
  const m = data.metrics;
  const d = (m.http_req_duration && m.http_req_duration.values) || {};
  const f = (m.http_req_failed && m.http_req_failed.values) || {};
  const r = (m.http_reqs && m.http_reqs.values) || {};
  const num = (x, dp = 1) => (typeof x === 'number' ? x.toFixed(dp) : String(x));
  return {
    'performance-testing/reports/baseline-summary.json': JSON.stringify(data, null, 2),
    stdout: `\n=== BASELINE SUMMARY ===\n` +
      `http_reqs: ${num(r.count, 0)}\n` +
      `http_req_failed(5xx/net): ${num((f.rate ?? 0) * 100, 2)}%\n` +
      `duration avg/med/p90/p95/max ms: ` +
      `${num(d.avg)} / ${num(d.med)} / ${num(d['p(90)'])} / ${num(d['p(95)'])} / ${num(d.max)}\n` +
      `NOTE: 429 rate-limit responses are expected (60/min/IP) and reported separately.\n`,
  };
}