import { test, expect, goto, fixtures } from './helpers';

test('team activity rotates without navigating or exposing edit to visitors @responsive', async ({page}, info) => {
  const team = fixtures(info).nodes.Team.id;
  await goto(page, '/es/team-wall/' + team + '?source=wall', info);
  const original = page.url();
  const wall = page.locator('.view-team-wall article.node--type-team-post').first();
  const title = await wall.locator('h2').innerText();
  const block = page.locator('.block-views-blockactions-block-1');
  const current = block.locator('.views-row:not([hidden])');
  await expect(current).toHaveCount(1);
  const initial = await current.evaluate(row => row.innerHTML);
  await expect.poll(() => current.evaluate(row => row.innerHTML), { timeout: 9500 }).not.toEqual(initial);
  expect(page.url()).toBe(original);
  await expect(block.locator('.pager')).toHaveCount(0);
  await expect(page.locator('#block-team-actions a[href*="edit"]')).toHaveCount(0);
  await expect(page.locator('#block-team-actions a[href*="join_team="]')).toHaveCount(1);
  await page.reload();
  await expect(wall.locator('h2')).toHaveText(title);
});

test.describe('team administration', () => {
  test.use({ role: 'admin' });
  test('team administrator retains edit access', async ({page}, info) => {
    await goto(page, '/en/team-wall/' + fixtures(info).nodes.Team.id, info);
    await expect(page.locator('#block-team-actions a[href$="/edit"]')).toHaveCount(1);
  });
});

test('site opens the dootronics dashboard in the negotiated language @responsive', async ({page}, info) => {
  for (const url of ['/', '/es']) {
    await goto(page, url, info);
    await expect(page.locator('.view-id-dootronics_dashboard')).toBeVisible();
    expect(new URL(page.url()).pathname).toMatch(url === '/' ? /^\/en/ : /^\/es/);
  }
});

test('school world map fills its height after fitting markers @responsive', async ({page}, info) => {
  await goto(page, '/en/content/edoovillages-dashboard', info);
  const map = page.locator('#map-edoovillage');
  await map.scrollIntoViewIfNeeded();
  await expect(map).toHaveAttribute('aria-busy', 'false');
  await expect.poll(() => map.evaluate(el => {
    const tiles = Array.from(el.querySelectorAll('.leaflet-tile-loaded'), tile => tile.getBoundingClientRect());
    const rect = el.getBoundingClientRect();
    return Math.min(...tiles.map(t => t.top)) <= rect.top + 1 && Math.max(...tiles.map(t => t.bottom)) >= rect.bottom - 1;
  })).toBe(true);
});

test('activity pauses for keyboard focus and cycles through all ten entries locally', async ({page}, info) => {
  await page.clock.install();
  const requests: string[] = [];
  page.on('request', request => {
    if (request.url().includes('/views/ajax')) requests.push(request.url());
  });
  await goto(page, '/en/team-wall/' + fixtures(info).nodes.Team.id + '?page=0', info);
  const original = page.url();
  const list = page.locator('.block-views-blockactions-block-1 .view-content');
  const rows = list.locator(':scope > .views-row');
  await expect(rows).toHaveCount(10);
  await expect(list).toHaveClass(/is-rotating/);
  const current = () => rows.evaluateAll(items => items.flatMap((row, i) => row.hasAttribute('hidden') ? [] : [i]));
  const link = rows.first().locator('a').first();
  await link.focus();
  await page.clock.runFor(4500);
  expect(await current()).toEqual([0]);
  await link.blur();
  for (let i = 1; i <= 10; i++) {
    await page.clock.runFor(4000);
    expect(await current()).toEqual([i % 10]);
    expect(page.url()).toEqual(original);
  }
  expect(requests).toEqual([]);
});

test('school pins have accessible names when individual schools are visible', async ({page}, info) => {
  await page.route('**/api/map-points/edoovillage**', route => route.fulfill({
    json: { points: [{lat: 12, lon: 14, title: 'E2E School', id: 1, count: 1}], total: 1, bounds: [[12, 14], [12, 14]] },
  }));
  await goto(page, '/en/content/edoovillages-dashboard', info);
  const map = page.locator('#map-edoovillage');
  await map.scrollIntoViewIfNeeded();
  await expect(map.locator('img.leaflet-marker-icon')).toHaveAttribute('alt', 'E2E School');
});
