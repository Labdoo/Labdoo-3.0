import http from 'k6/http';
import { check, sleep } from 'k6';
import crypto from 'k6/crypto';

export const options = {
  vus: 5,
  duration: '30s',
  thresholds: {
    http_req_duration: ['p(95)<2000'],
    http_req_failed: ['rate<0.02'],
    checks: ['rate==1'],
  },
};

const base = 'http://127.0.0.1:18411';
if (!__ENV.LABDOO_EXPECTED_ROOT) throw new Error('Provide the active checkout path');
const root = crypto.sha256(__ENV.LABDOO_EXPECTED_ROOT, 'hex');
const isolated = r => r.headers['X-Labdoo-E2e'] === 'integration' && r.headers['X-Labdoo-E2e-Root'] === root;
const query = '?origin_country=ES&destination_country=DE&load=0';
const path = '/content/dootrips-dashboard';

export function setup() {
  const page = http.get(base + '/en' + path + query);
  if (!isolated(page) || page.status !== 200) throw new Error('Unexpected checkout or site');
  const title = page.html().find('.view-id-dootrips_dashboard tbody .views-field-title a').first().text().trim();
  if (!title) throw new Error('Prepare the isolated dootrip filter fixture first');
  return title;
}

export default function (title) {
  const n = (__VU + __ITER) % 4;
  const prefix = base + (n < 2 ? '/en' : '/es');
  const map = n % 2 === 1;
  const response = http.get(prefix + (map ? '/api/map-points/dootrip' : path) + query);
  check(response, {
    'HTTP 200': r => r.status === 200,
    'isolated checkout': isolated,
    'same matching trip in map and table': r => map
      ? r.json().length === 2 && r.json().every(point => point.title === title)
      : r.html().find('.view-id-dootrips_dashboard tbody tr').size() === 1 && r.body.includes(title),
  });
  sleep(1);
}
