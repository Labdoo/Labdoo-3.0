import http from 'k6/http';
import { check, sleep } from 'k6';
import crypto from 'k6/crypto';

// Exercise the four membership checks after the Playwright volunteer leaves.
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
const fixtures = JSON.parse(open('../upgrade/.local/state/integration-fixtures.json'));
const team = fixtures.nodes.Team.id;
const auth = JSON.parse(open('../upgrade/.local/state/auth-integration-basic.json'));
const session = auth.cookies.find(c => c.domain === '127.0.0.1' && /^S?SESS/.test(c.name));
if (!session) throw new Error('Missing isolated volunteer session');
const paths = ['/node/add/team_post?team_id=', '/node/add/task_team?team_id=', '/team-members/', '/team-tasks/'];
const params = { redirects: 0, cookies: { [session.name]: session.value } };

function local(response) {
  const headers = Object.fromEntries(Object.entries(response.headers).map(([k, v]) => [k.toLowerCase(), v]));
  return headers['x-labdoo-e2e-root'] === hash && headers['x-labdoo-e2e'] === 'integration';
}

export function setup() {
  const probe = http.get(base + '/en', { redirects: 0 });
  if (!local(probe) || probe.status !== 200) throw new Error('Incorrect isolated target');
  const account = http.get(base + '/en/user/' + encodeURIComponent(fixtures.accounts.basic.name) + '/dashboard', params);
  if (!local(account) || account.status !== 200) throw new Error('Expected authenticated session');
}

export default function () {
  const path = paths[(__VU + __ITER) % paths.length];
  const response = http.get(base + '/en' + path + team, { ...params, responseCallback: http.expectedStatuses(403) });
  check(response, {
    'isolated checkout': local,
    'access denied after leaving': r => r.status === 403,
  });
  sleep(1);
}
