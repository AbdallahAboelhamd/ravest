// Shared k6 configuration for Ravest backend performance tests.
// Read-only: defines targets and weights only. No app code is touched.

import http from 'k6/http';

export const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8899';

// Public (no-auth) endpoints. weight = relative traffic share.
// `expect` lists HTTP codes considered "handled" (429 = realistic rate-limit ceiling).
export const PUBLIC_ENDPOINTS = [
  { method: 'GET', path: '/api/v1/config', weight: 8, expect: [200] },
  { method: 'GET', path: '/api/v1/faqs', weight: 10, expect: [200] },
  { method: 'GET', path: '/api/v1/customer/categories', weight: 12, expect: [200] },
  { method: 'GET', path: '/api/v1/customer/garment-types', weight: 8, expect: [200] },
  {
    method: 'GET',
    path: '/api/v1/customer/laundries?lat=24.7136&lng=46.6753&per_page=20',
    weight: 42,
    expect: [200, 429],
    heavy: true,
  },
  {
    method: 'GET',
    path: '/api/v1/customer/laundries?lat=21.4858&lng=39.1925&per_page=20',
    weight: 20,
    expect: [200, 429],
    heavy: true,
  },
];

// Expand weighted endpoints into a flat pick-list.
export function weightedPicklist(endpoints = PUBLIC_ENDPOINTS) {
  const list = [];
  for (const ep of endpoints) {
    for (let i = 0; i < ep.weight; i++) list.push(ep);
  }
  return list;
}

// Common thresholds. 429 is NOT counted as a failed request here (realistic ceiling),
// but any 5xx / network error is. p95 latency budget is generous for localhost dev.
export const COMMON_THRESHOLDS = {
  http_req_failed: ['rate<0.10'], // 5xx + network errors only (4xx excluded via responseCallback)
  http_req_duration: ['p(95)<2000'],
};

// Treat 200–499 as "expected" (4xx incl. 429 = handled); 5xx and network errors (0) fail.
export const RESPONSE_CALLBACK = http.expectedStatuses(200, 499);