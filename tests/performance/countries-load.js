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
if (!root || base !== 'http://127.0.0.1:18411') throw new Error('Use the isolated local checkout only');
const identity = crypto.sha256(root, 'hex');
const guarded = response => response.status === 200
  && response.headers['X-Labdoo-E2e'] === 'integration'
  && response.headers['X-Labdoo-E2e-Root'] === identity;

export function setup() {
  const home = http.get(base + '/en');
  if (!guarded(home)) throw new Error('Unexpected site or checkout');
  const total = Number(home.html().find('.ldn-metric[href="/en/statistics/countries"] strong').text());
  if (!total) throw new Error('Missing country count');
  return total;
}

export default function (total) {
  const language = (__VU + __ITER) % 2 ? 'en' : 'es';
  const page = http.get(base + '/' + language + '/statistics/countries');
  check(page, {
    'isolated checkout and HTTP 200': guarded,
    'all countries are listed': r => (r.body.match(/<li data-country=/g) || []).length === total,
    'localized school filter link': r => r.body.includes('/' + language + '/content/edoovillages-dashboard?combine=&amp;related_entity_autocomplete=&amp;field_country_value=AO'),
    'localized heading': r => r.body.includes(language === 'es' ? 'Escuelas por país' : 'Schools by country'),
  });
  sleep(1);
}
