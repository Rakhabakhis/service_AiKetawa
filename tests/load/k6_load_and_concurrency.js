import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';

/**
 * Load & Concurrency Test Script for AI Ketawa
 *
 * Run public traffic + concurrency test:
 *   BASE_URL=http://127.0.0.1:8000 TEST_TOKEN=YOUR_3_USE_TOKEN k6 run tests/load/k6_load_and_concurrency.js
 */
const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const TEST_TOKEN = __ENV.TEST_TOKEN || '';

const aiSuccessCount = new Counter('ai_success_count');

export const options = {
  scenarios: {
    public_traffic: {
      executor: 'ramping-vus',
      exec: 'publicTraffic',
      startVUs: 1,
      stages: [
        { duration: '15s', target: 30 },
        { duration: '30s', target: 80 },
        { duration: '10s', target: 0 },
      ],
    },
    double_click_quota_race: {
      executor: 'per-vu-iterations',
      exec: 'quotaRaceCheck',
      vus: 10,
      iterations: 1,
      startTime: '5s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.05'],
    'http_req_duration{scenario:public_traffic}': ['p(95)<500'],
  },
};

export function publicTraffic() {
  const home = http.get(`${BASE_URL}/`);
  check(home, { 'home status 200': (r) => r.status === 200 });

  const apiPublic = http.get(`${BASE_URL}/api/content/public`, {
    headers: { Accept: 'application/json' },
  });
  check(apiPublic, { 'public api 200': (r) => r.status === 200 });

  sleep(0.5);
}

export function quotaRaceCheck() {
  if (!TEST_TOKEN) {
    return;
  }

  const res = http.post(
    `${BASE_URL}/api/ai/generate-joke`,
    JSON.stringify({
      prompt: 'jokes ngoding hari senin',
      category: 'Kantor',
    }),
    {
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Access-Token': TEST_TOKEN,
      },
    }
  );

  if (res.status === 200) {
    aiSuccessCount.add(1);
  }

  // Must either succeed (200), hit atomic lock (429), exhaust quota (403), or fail safely (503)
  check(res, {
    'safe concurrency status': (r) => [200, 403, 429, 503].includes(r.status),
  });
}
