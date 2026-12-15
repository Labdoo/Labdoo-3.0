import { test, expect, goto, fixtures } from './helpers';

test.use({ role: 'admin' });
test('edit shows each distinct hub point once and no spare device map @responsive', async ({ page }, info) => {
  await page.route('https://unpkg.com/leaflet@*/**', route => route.abort());
  for (const [id, count] of [[115549, 2], [fixtures(info).nodes['Laptop Main'].id, 1]]) {
    await goto(page, '/en/node/' + id + '/edit', info);
    await expect(page.locator('script[src*="/static/vendor/"][src*="/dist/leaflet.js"]')).toHaveCount(1);
    await expect(page.locator('link[href*="/static/vendor/"][href*="/dist/leaflet.css"]')).toHaveCount(1);
    const field = page.locator('.field--name-field-locations');
    const maps = field.locator('.leaflet-container');
    await expect(maps).toHaveCount(count);
    await field.locator('[name="field_locations_add_more"]').click();
    await expect(maps).toHaveCount(count + 1);
  }
});
