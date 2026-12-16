import { test, expect, goto, stateDir } from './helpers';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import path from 'node:path';

async function fixture(operation: string) {
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.join(__dirname, 'support/dootrip-filters.php'),
  ], { env: { ...process.env, LABDOO_TRIP_OP: operation }, timeout: 60000 });
  return JSON.parse(stdout.split('TRIPS:')[1]);
}

test('dootrip country and load filters agree across table, map and CSV @responsive', async ({ page }, info) => {
  const language = info.project.name === 'mobile' ? 'es' : 'en';
  const dashboard = `/${language}/content/dootrips-dashboard`;
  await goto(page, dashboard, info);
  const form = page.locator('.ldn-sidebar .views-exposed-form').first();
  const load = form.locator('select[name="load"]');
  const origin = form.locator('select[name="origin_country"]');
  const destination = form.locator('select[name="destination_country"]');
  await expect(load).toBeVisible();
  await expect(origin).toHaveAccessibleName(language === 'en' ? 'Origin country' : 'País de origen');
  await expect(destination).toHaveAccessibleName(language === 'en' ? 'Destination country' : 'País de destino');
  await expect(load).toHaveAccessibleName(language === 'en' ? 'Load' : 'Ocupación');
  const data = await fixture('prepare');
  try {
    await origin.selectOption('ES');
    await destination.selectOption('DE');
    await load.selectOption('0');
    await form.locator('[type="submit"]').first().click();
    await expect(origin).toHaveValue('ES');
    await expect(destination).toHaveValue('DE');
    await expect(load).toHaveValue('0');
    const rows = page.locator('main .view-id-dootrips_dashboard tbody');
    await expect(rows).toContainText(data.free.title);
    await expect(rows).not.toContainText(data.full.title);
    await expect(rows).not.toContainText(data.reverse.title);
    const query = new URL(page.url()).search;
    const points = await page.request.get(`/${language}/api/map-points/dootrip${query}`);
    expect(points.ok()).toBe(true);
    const ids = (await points.json()).map((point: { id: number }) => point.id);
    expect(ids).toContain(data.free.id);
    expect(ids).not.toContain(data.full.id);
    expect(ids).not.toContain(data.reverse.id);
    const download = await page.locator('main .view-header a[href*="/export/csv/"]').getAttribute('href');
    const csv = await page.request.get(download!);
    expect(csv.ok()).toBe(true);
    const text = await csv.text();
    expect(text).toContain(data.free.title);
    expect(text).not.toContain(data.full.title);
    expect(text).not.toContain(data.reverse.title);
    await load.selectOption('1');
    await form.locator('[type="submit"]').first().click();
    await expect(rows).toContainText(data.full.title);
    await expect(rows).not.toContainText(data.free.title);
    await goto(page, dashboard + '?origin_country=DE', info);
    await expect(rows).toContainText(data.reverse.title);
    await expect(rows).not.toContainText(data.free.title);
    await goto(page, dashboard + '?destination_country=DE', info);
    await expect(rows).toContainText(data.free.title);
    await expect(rows).toContainText(data.full.title);
    await expect(rows).not.toContainText(data.reverse.title);
    await fixture('move');
    await goto(page, dashboard + query, info);
    await expect(page.locator('main .view-id-dootrips_dashboard tbody tr')).toHaveCount(0);
    expect(await (await page.request.get(`/${language}/api/map-points/dootrip${query}`)).json()).toEqual([]);
    await fixture('geocode');
    await goto(page, dashboard + '?destination_country=ES', info);
    await expect(rows).toContainText(data.free.title);
  } finally {
    await fixture('cleanup');
  }
});
