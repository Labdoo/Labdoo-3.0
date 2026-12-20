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
if (!__ENV.LABDOO_EXPECTED_ROOT) throw new Error('Missing local checkout path');
const hash = crypto.sha256(__ENV.LABDOO_EXPECTED_ROOT, 'hex');
function local(response) {
  const headers = Object.fromEntries(Object.entries(response.headers).map(([k, v]) => [k.toLowerCase(), v]));
  return headers['x-labdoo-e2e-root'] === hash && headers['x-labdoo-e2e'] === 'integration';
}
export function setup() {
  const page = http.get(base + '/en');
  if (page.status !== 200 || !local(page)) throw new Error('Wrong checkout or site');
}

const paths = [
  ['/en/related-dootronics/51609', body => body.includes('views-table') && !body.includes('name="action"')],
  ['/en/node/16086', body => body.includes('dootrip-000000004-') && body.includes('geolocation-map-wrapper')],
  ['/en/content/000000334', body => body.includes('geolocation-map-wrapper') && !body.includes('Pick me up (')],
  ['/en/content/labdoo-social-network-how-it-works', body => body.includes('Table of contents') && body.includes('aria-current="page"')],
  ['/es/team-wall/23', body => {
    const activity = body.split('view-id-actions view-display-id-block_1')[1]?.split('</aside>')[0];
    return body.includes('join_team=23') && !body.includes('destination=/es/node/23/edit')
      && activity && (activity.match(/class="views-row"/g) || []).length === 10
      && !activity.includes('pager__item');
  }],
  ['/en', body => body.includes('view-id-dootronics_dashboard') && body.includes('/en/content/glits-good-labdoo-habits')],
  ['/en/content/edoovillages-dashboard', body => body.includes('id="map-edoovillage"')],
];
export default function () {
  const [url, validate] = paths[(__VU + __ITER) % paths.length];
  const response = http.get(base + url);
  check(response, {
    'isolated checkout': local,
    'HTTP 200': r => r.status === 200,
    [url]: r => validate(r.body),
  });
  sleep(1);
}
