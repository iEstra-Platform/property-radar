import http from 'k6/http';
import { check, sleep } from 'k6';

const baseUrl = (__ENV.BASE_URL || 'http://localhost:8080').replace(/\/$/, '');
const vus = Number(__ENV.VUS || 10);
const duration = __ENV.DURATION || '2m';

export const options = {
  scenarios: {
    discovery: { executor: 'constant-vus', vus, duration, gracefulStop: '15s' },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(50)<300', 'p(95)<1000', 'p(99)<2000'],
  },
};

const requests = [
  ['/api/v1/properties?per_page=24', 'PropertyRadar feed'],
  ['/api/v1/condos?per_page=24', 'CondoRadar feed'],
  ['/api/v1/condos/developers?per_page=24', 'Developer feed'],
  ['/api/v1/intelligence/comparables?per_page=24', 'Comparable feed'],
];

export default function publicDiscovery() {
  const [path, label] = requests[Math.floor(Math.random() * requests.length)];
  const response = http.get(`${baseUrl}${path}`, {
    headers: { Accept: 'application/json', 'X-Load-Test': 'isolated-public-discovery' },
    tags: { route: label },
    timeout: '10s',
  });

  check(response, {
    [`${label} returns success`]: (result) => result.status === 200,
    [`${label} stays a bounded JSON feed`]: (result) => {
      try {
        const body = result.json();
        return Array.isArray(body.data) && body.data.length <= 50;
      } catch {
        return false;
      }
    },
  });
  sleep(0.25 + Math.random() * 0.75);
}
