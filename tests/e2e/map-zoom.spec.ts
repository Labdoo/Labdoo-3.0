import { test, expect, goto } from './helpers';
import type { Locator } from '@playwright/test';

async function expectSingleWorld(map: Locator) {
  await expect.poll(() => map.evaluate(el => {
    const tiles = Array.from(el.querySelectorAll<HTMLImageElement>('img.leaflet-tile-loaded'));
    const rect = el.getBoundingClientRect();
    const visible = tiles.filter(tile => {
      const box = tile.getBoundingClientRect();
      return box.left < rect.right - 1 && box.right > rect.left + 1 &&
        box.top < rect.bottom - 1 && box.bottom > rect.top + 1;
    });
    // The same z/x/y tile may come from different OpenStreetMap subdomains.
    const paths = visible.map(tile => new URL(tile.src).pathname);
    const boxes = visible.map(tile => tile.getBoundingClientRect());
    return {
      repeats: paths.length - new Set(paths).size,
      left: Math.min(...boxes.map(box => box.left)) <= rect.left + 1,
      right: Math.max(...boxes.map(box => box.right)) >= rect.right - 1,
      top: Math.min(...boxes.map(box => box.top)) <= rect.top + 1,
      bottom: Math.max(...boxes.map(box => box.bottom)) >= rect.bottom - 1,
    };
  })).toEqual({ repeats: 0, left: true, right: true, top: true, bottom: true });
}

for (const type of ['dootronic', 'dootrip', 'hub', 'edoovillage', 'labdooer']) {
  test.describe(type, () => {
    test.use({ role: type === 'labdooer' ? 'admin' : 'anonymous' });
    test('world map fits once at minimum zoom @responsive', async ({ page }, info) => {
      await page.route('**/api/map-points/**', route => route.fulfill({
        json: {
          points: [{ lat: 10, lon: 5, count: 8 }, { lat: 25, lon: 75, id: 1, title: 'Example location' }],
          bounds: [[-60, -170], [65, 170]],
        },
      }));
      await goto(page, type === 'labdooer' ? '/en/labdooers' : '/en/content/' + type + 's-dashboard', info);
      const map = page.locator('#map-' + type);
      await map.scrollIntoViewIfNeeded();
      await expect(map.locator('.ldn-server-cluster')).toBeVisible();
      await expect(map.locator('img.leaflet-marker-icon')).toHaveAttribute('alt', 'Example location');
      await expectSingleWorld(map);
      const minus = map.locator('.leaflet-control-zoom-out');
      await expect(minus).toHaveClass(/leaflet-disabled/);
      if (type === 'dootronic') {
        await map.locator('.leaflet-control-zoom-in').click();
        await expect(minus).not.toHaveClass(/leaflet-disabled/);
        await minus.click();
        await expect(minus).toHaveClass(/leaflet-disabled/);
        await page.setViewportSize({ width: info.project.name === 'mobile' ? 900 : 390, height: 850 });
        await expectSingleWorld(map);
        await expect(minus).toHaveClass(/leaflet-disabled/);
      }
    });
  });
}

test('a worldwide trajectory fits on one map on the entity page @responsive', async ({ page }, info) => {
  await page.route('**/api/node-trajectory/749*', route => route.fulfill({
    json: [{ lat: 10, lon: -165 }, { lat: 20, lon: 165 }],
  }));
  await goto(page, '/en/node/749', info);
  const wrapper = page.locator('.geolocation-map-wrapper').first();
  await wrapper.scrollIntoViewIfNeeded();
  await expect(wrapper.locator('.labdoo-map-numbered-marker')).toHaveCount(2);
  const map = wrapper.locator('.leaflet-container');
  await expectSingleWorld(map);
  await expect.poll(() => wrapper.evaluate(el => {
    const provider = (window as any).Drupal.geolocation.maps.initializedMaps.get(el.id);
    return provider.leafletMap.getZoom() === provider.leafletMap.getMinZoom();
  })).toBe(true);
});
