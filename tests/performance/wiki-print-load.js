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
const base = __ENV.BASE_URL || 'http://127.0.0.1:18411';
const root = __ENV.LABDOO_EXPECTED_ROOT;
const port = __ENV.LABDOO_LOCAL_PORT || '18411';
if (!['18411', '18421'].includes(port) || base !== `http://127.0.0.1:${port}` || !root) throw new Error('Use the isolated local checkout only');
const identity = crypto.sha256(root, 'hex');
const header = (response, name) => Object.entries(response.headers).find(([key]) => key.toLowerCase() === name)?.[1];
const guarded = response => response.status === 200
  && header(response, 'x-labdoo-e2e') === 'integration'
  && header(response, 'x-labdoo-e2e-root') === identity;

export function setup() {
  if (!guarded(http.get(base + '/en'))) throw new Error('Wrong checkout or site');
}

const requests = [
  ['/de/wiki/book/export/html/12?scope=page', body => body.includes('Information für Edoovillages (Schulen)') && (body.match(/<article>/g) || []).length === 1],
  ['/de/wiki/book/export/html/12?scope=chapter', body => body.includes('Information für Edoovillages (Schulen)') && (body.match(/<article>/g) || []).length > 1],
  ['/en/wiki?langcode_1=de', body => body.includes('/de/content/information-fuer-edoovillages-schulen')],
  ['/de/wiki/book/export/html/12', body => body.includes('Information für Edoovillages (Schulen)') && (body.match(/<article>/g) || []).length > 1],
  ['/en/content/labdooorg-deutschland', body => body.includes('<strong>Die o.a.') && body.includes('class="branches"')],
];
export default function () {
  const [path, validate] = requests[(__ITER + __VU) % requests.length];
  const response = http.get(base + path);
  check(response, {
    'isolated checkout and HTTP 200': guarded,
    [path]: r => validate(r.body),
  });
  sleep(1);
}
