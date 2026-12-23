import { test, expect, goto, stateDir, variant } from './helpers';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import path from 'node:path';

test('Countries lists every active code by descending school count and links to Angola @responsive', async ({ page }, info) => {
  await goto(page, '/en', info);
  const trips = page.locator('.ldn-metric', { hasText: 'Dootrips' });
  await expect(trips).toHaveAttribute('href', '/en/content/dootrips-dashboard');
  const tripCount = Number((await trips.locator('strong').innerText()).replaceAll(',', ''));
  const metric = page.locator('.ldn-metric').filter({ hasText: 'Countries' });
  const total = Number(await metric.locator('strong').innerText());
  await expect(metric).toHaveAttribute('href', '/en/statistics/countries');
  await metric.click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Schools by country');
  const cards = page.locator('.school-countries [data-country]');
  await expect(cards).toHaveCount(total);
  const rows = await cards.evaluateAll(items => items.map(item => ({
    code: item.getAttribute('data-country')!,
    count: Number(item.querySelector('strong')!.textContent),
    href: item.querySelector('a')?.getAttribute('href'),
  })));
  expect(new Set(rows.map(row => row.code)).size).toBe(total);
  expect(rows.filter(row => ['UK', 'GB'].includes(row.code)).map(row => row.code)).toEqual(['GB']);
  const britain = page.locator('[data-country="GB"]');
  await expect(britain.locator('.school-countries__name')).toHaveText('United Kingdom');
  const flag = britain.locator('.iti__flag.iti__gb');
  await expect(flag).toBeVisible();
  expect(await flag.evaluate(async element => {
    const style = getComputedStyle(element);
    const url = style.backgroundImage.match(/^url\(["']?([^"')]+)["']?\)$/)?.[1];
    if (!url || new URL(url).origin !== location.origin) return false;
    const sprite = new Image();
    sprite.src = url;
    await sprite.decode();
    return sprite.naturalWidth > 0 && parseFloat(style.backgroundPositionX) < 0;
  })).toBe(true);
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), variant(info), 'php:eval',
    String.raw`$db = \Drupal::database();
    $schools = $db->query("SELECT COUNT(DISTINCT n.nid) FROM {node_field_data} n JOIN {node__field_country} c ON c.entity_id = n.nid WHERE n.type = 'edoovillage' AND n.status = 1 AND c.deleted = 0 AND UPPER(c.field_country_value) IN ('GB', 'UK')")->fetchField();
    $trips = $db->query("SELECT COUNT(*) FROM {node} WHERE type = 'dootrip'")->fetchField();
    echo 'TOTALS:' . json_encode([(int) $schools, (int) $trips]);`,
  ]);
  expect([Number(await britain.locator('strong').innerText()), tripCount]).toEqual(JSON.parse(stdout.split('TOTALS:')[1]));
  const counts = rows.map(row => row.count);
  expect(counts).toEqual([...counts].sort((a, b) => b - a));
  expect(counts[0]).toBeGreaterThan(0);
  expect(counts.at(-1)).toBe(0);
  for (const row of rows) {
    if (row.count) expect(row.href).toBe('/en/content/edoovillages-dashboard?combine=&related_entity_autocomplete=&field_country_value=' + row.code);
    else expect(row.href).toBeUndefined();
  }
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
  await page.locator('.school-countries').evaluate(element => element.scrollIntoView());
  await page.screenshot({ path: info.outputPath('countries.png') });
  const search = page.getByRole('searchbox', { name: 'Search countries' });
  await search.fill('  ANgOlA ');
  await expect(cards.filter({ visible: true })).toHaveCount(1);
  const angola = page.locator('[data-country="AO"]');
  await expect(angola).toContainText('Angola');
  const schools = Number(await angola.locator('strong').innerText());
  await angola.getByRole('link', { name: /View schools/ }).click();
  await expect(page.locator('select[name="field_country_value"]').first()).toHaveValue('AO');
  await expect(page.locator('main .view-edoovillages tbody tr')).toHaveCount(schools);
});

test('Spanish country search ignores accents, reports no matches and resets @responsive', async ({ page }, info) => {
  await goto(page, '/es/statistics/countries', info);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Escuelas por país');
  const search = page.getByRole('searchbox', { name: 'Buscar países' });
  await search.fill('espana');
  const matches = page.locator('.school-countries [data-country]:visible');
  await expect(matches).toHaveCount(1);
  await expect(matches).toContainText('España');
  await expect(matches.locator('.iti__flag.iti__es')).toBeVisible();
  await expect(page.locator('.ldn-metric[href="/es/content/dootrips-dashboard"]')).toContainText('Dootrips');
  await expect(matches.getByRole('link')).toHaveAttribute('href', /^\/es\/content\/edoovillages-dashboard\?.*field_country_value=ES$/);
  await search.fill('zzzzzz');
  await expect(matches).toHaveCount(0);
  await expect(page.locator('.school-countries [role="status"]')).toBeVisible();
  await search.fill('');
  expect(await matches.count()).toBeGreaterThan(100);
});

test('the British school filter accepts the canonical code and includes legacy schools', async ({ page }, info) => {
  await goto(page, '/en/statistics/countries', info);
  const britain = page.locator('[data-country="GB"]');
  const count = Number(await britain.locator('strong').innerText());
  // A country may be active only through hubs or devices.
  if (!count) {
    await expect(britain.getByRole('link')).toHaveCount(0);
    return;
  }
  await britain.getByRole('link').click();
  await expect(page.locator('select[name="field_country_value"]').first()).toHaveValue('GB');
  await expect(page.locator('main .view-edoovillages tbody tr')).toHaveCount(Math.min(count, 50));
});

test('the legacy unknown country opens a valid filtered school list', async ({ page }, info) => {
  await goto(page, '/en/statistics/countries', info);
  const unknown = page.locator('[data-country="XX"]');
  await expect(unknown).toContainText('Unknown country');
  await unknown.getByRole('link').click();
  await expect(page.locator('select[name="field_country_value"]').first()).toHaveValue('XX');
  await expect(page.locator('main .messages--error')).toHaveCount(0);
  await expect(page.locator('main .view-edoovillages tbody tr').first()).toBeVisible();
});

test.describe('signed-in visitors', () => {
  test.use({ role: 'basic' });

  test('the German country grid keeps localized links on a repeat visit', async ({ page }, info) => {
    for (let visit = 0; visit < 2; visit++) {
      await goto(page, '/de/statistics/countries', info);
      await expect(page.locator('body')).toHaveClass(/user-logged-in/);
      await expect(page.getByRole('heading', { level: 1 })).toHaveText('Schulen nach Land');
      const germany = page.locator('[data-country="DE"] a');
      await expect(germany).toContainText('Deutschland');
      await expect(germany).toHaveAttribute('href', /^\/de\/content\/edoovillages-dashboard\?.*field_country_value=DE$/);
    }
  });
});
