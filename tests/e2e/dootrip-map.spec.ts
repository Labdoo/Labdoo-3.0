import { execFile } from 'node:child_process';
import path from 'node:path';
import { promisify } from 'node:util';
import { expect, goto, stateDir, test } from './helpers';

async function fixture(operation: 'create' | 'cleanup') {
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.join(__dirname, 'support/dootrip-map.php'),
  ], { env: { ...process.env, LABDOO_TRIP_MAP_OP: operation } });
  return stdout.match(/TRIP_MAP_ID:(\d+)/)?.[1];
}

for (const role of ['admin', 'basic'] as const) {
  test.describe(`dootrip map as ${role}`, () => {
    test.use({ role });
    test('edit keeps both Leaflet maps usable without Google Maps @responsive', async ({ page }, info) => {
      const nid = await fixture('create');
      try {
        expect(nid).toBeTruthy();
        const google: string[] = [];
        const geocoding: string[] = [];
        page.on('request', request => {
          const url = new URL(request.url());
          if (/^(maps|mt\d+)\.(googleapis\.com|google\.com|google\.cn)$/.test(url.hostname)) {
            google.push(url.origin + url.pathname);
          }
          if (url.pathname.includes('/geocoder/api/')) geocoding.push(url.pathname);
        });
        expect((await goto(page, `/en/node/${nid}/edit`, info)).status()).toBe(200);
        expect(google, 'No Google Maps bootstrap on form load').toEqual([]);
        for (const endpoint of ['origin', 'destination']) {
          const field = page.locator(`.field--name-field-${endpoint}-of-the-trip`);
          const address = field.locator('.geofield-map-search');
          if (role === 'admin') {
            await address.click();
            await expect(address).toBeFocused();
          }
          else {
            await expect(address).toHaveCount(0);
          }
          const map = field.locator('.leaflet-container');
          const marker = map.locator('.leaflet-marker-icon');
          await expect(marker).toBeVisible();
          if (role === 'basic') await expect(marker).toHaveAccessibleName(new RegExp(endpoint, 'i'));
          await expect(map.locator('.leaflet-control-layers-base').getByText(/Google/i)).toHaveCount(0);
          await expect(map.locator('img.leaflet-tile-loaded[src*="openstreetmap.org"]').first()).toBeVisible();
          const latitude = field.locator('input[name$="[lat]"]');
          const previous = await latitude.inputValue();
          await map.click({ position: { x: 90, y: 120 } });
          await expect(latitude).not.toHaveValue(previous);
          await expect(page.locator('body')).not.toContainText(/This page can['’]t load Google Maps correctly/i);
        }
        expect(google).toEqual([]);
        if (role === 'basic') expect(geocoding).toEqual([]);
      }
      finally {
        await fixture('cleanup');
      }
    });
  });
}
