// Smoke test — 1 VU, one pass over every critical public endpoint.
// Purpose: verify the backend serves each endpoint without 5xx / network errors.
// 429 (rate limit) is accepted as a handled response, not a failure.

import http from 'k6/http';
import { check, sleep } from 'k6';
import { BASE_URL, PUBLIC_ENDPOINTS, COMMON_THRESHOLDS, RESPONSE_CALLBACK } from './config.js';

// Only 5xx / network errors count as failures; 4xx (incl. 429) are "handled".
http.setResponseCallback(RESPONSE_CALLBACK);

export const options = {
  vus: 1,
  iterations: 1,
  thresholds: COMMON_THRESHOLDS,
  tags: { scenario: 'smoke' },
};

export default function () {
  for (const ep of PUBLIC_ENDPOINTS) {
    const res = http.request(ep.method, `${BASE_URL}${ep.path}`, null, {
      headers: { Accept: 'application/json' },
      tags: { endpoint: ep.path.split('?')[0] },
    });

    const handled = ep.expect.includes(res.status);
    check(res, {
      [`${ep.method} ${ep.path.split('?')[0]} handled (${ep.expect.join('/')})`]: () => handled,
    });

    // Surface (but do not fail on) rate limiting during smoke.
    if (res.status === 429) {
      console.log(`RATE-LIMITED (expected): ${ep.path}`);
    }
    sleep(0.3);
  }
}