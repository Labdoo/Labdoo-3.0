import { test, expect, goto } from './helpers';

test('Countries lists every active code by descending school count and links to Angola @responsive', async ({ page }, info) => {
  await goto(page, '/en', info);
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
  await expect(matches.getByRole('link')).toHaveAttribute('href', /^\/es\/content\/edoovillages-dashboard\?.*field_country_value=ES$/);
  await search.fill('zzzzzz');
  await expect(matches).toHaveCount(0);
  await expect(page.locator('.school-countries [role="status"]')).toBeVisible();
  await search.fill('');
  expect(await matches.count()).toBeGreaterThan(100);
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
