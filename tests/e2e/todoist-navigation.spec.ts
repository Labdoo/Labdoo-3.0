import { test, expect, goto, fixtures } from './helpers';

for (const role of ['anonymous', 'admin'] as const) {
  test.describe(role, () => {
    test.use({ role });
    test('navigation stays below the toolbar and closes on outside click @responsive', async ({ page }, info) => {
      await goto(page, '/en/node/16086', info);
      await page.evaluate(() => window.scrollTo(0, 620));
      const header = page.locator('.ldn-header__inner');
      const toolbar = page.locator('.labdoo-admin-toolbar');
      const offset = await toolbar.isVisible() ? (await toolbar.boundingBox())!.height : 0;
      const top = (await header.boundingBox())!.y;
      expect(top).toBeGreaterThanOrEqual(offset - 1);
      expect(top).toBeLessThan(offset + 12);
      const toggle = header.locator('.ldn-menu-toggle');
      if (await toggle.isVisible()) await toggle.click();
      const group = header.locator('details').first();
      await group.locator('summary').first().click();
      await expect(group).toHaveAttribute('open', '');
      await page.mouse.click(5, page.viewportSize()!.height - 90);
      await expect(header.locator('details[open]')).toHaveCount(0);
      await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    });
  });
}

test('device and travel maps fill the content area with visible markers @responsive', async ({ page }, info) => {
  for (const path of ['/en/content/000000334', '/es/node/16086', fixtures(info).nodes['Laptop Main'].path]) {
    await goto(page, path, info);
    const field = page.locator('main .field--name-field-locations').first();
    await field.scrollIntoViewIfNeeded();
    const map = field.locator('.leaflet-container').first();
    await expect(map.locator('.leaflet-marker-icon').first()).toBeVisible();
    expect((await map.boundingBox())!.width).toBeGreaterThan((await field.boundingBox())!.width * 0.85);
    await expect.poll(() => map.evaluate(el => {
      const area = el.getBoundingClientRect();
      return Array.from(el.querySelectorAll('.leaflet-marker-icon')).some(marker => {
        const box = marker.getBoundingClientRect();
        return box.right > area.left && box.left < area.right && box.bottom > area.top && box.top < area.bottom;
      });
    })).toBe(true);
  }
});

test('trip identifiers follow the assigned count and precede weight @responsive', async ({ page }, info) => {
  await goto(page, '/en/node/16086', info);
  const fields = await page.locator('main .field').evaluateAll(nodes => nodes.map(n => n.className.match(/field--name-([\w-]+)/)?.[1]));
  expect(fields.slice(fields.indexOf('field-number-of-doojects-assigne'), fields.indexOf('field-number-of-doojects-assigne') + 3))
    .toEqual(['field-number-of-doojects-assigne', 'field-laptops', 'field-dootrip-weight']);
});

test.describe('authenticated controls', () => {
  test.use({ role: 'admin' });
  test('contact copy has a visible check mark with pointer and keyboard @responsive', async ({ page }, info) => {
    await goto(page, '/en/user/' + fixtures(info).accounts.basic.id + '/contact', info);
    const input = page.locator('input[name=copy]');
    await expect(input).toHaveCSS('appearance', 'auto');
    await input.click();
    await expect(input).toBeChecked();
    await input.press('Space');
    await expect(input).not.toBeChecked();
  });
});

test.describe('team notices', () => {
  test.use({ role: 'basic' });
  test('dismiss button never covers team status text @responsive', async ({ page }, info) => {
    await goto(page, '/en/team/leave/' + fixtures(info).nodes.Team.id, info);
    const msg = page.locator('.messages--status').first();
    const close = msg.locator('button.button--dismiss');
    const box = (await close.boundingBox())!;
    for (const el of await msg.locator('.messages__header, .messages__content').all()) {
      const text = (await el.boundingBox())!;
      expect(text.x + text.width).toBeLessThanOrEqual(box.x);
    }
    await close.click();
    await expect(msg).toHaveClass(/visually-hidden/);
    expect((await msg.boundingBox())!.width).toBeLessThanOrEqual(1);
  });
});

test('wiki chapter sidebar includes siblings and highlights the current page @responsive', async ({ page }, info) => {
  const { Book, Alpha, Zulu } = fixtures(info).wiki;
  await goto(page, Alpha.path, info);
  const tree = page.locator('.mini-wiki-navigation');
  await expect(tree.locator('[aria-current=page]')).toHaveText(Alpha.title);
  const chapters = tree.locator('li').filter({ hasText: Book.title }).locator('ul > li > a');
  await expect(chapters).toHaveText([Alpha.title, Zulu.title]);
  await chapters.last().click();
  await expect(tree.locator('[aria-current=page]')).toHaveText(Zulu.title);
});

test('trip neighbors use the public number instead of the node ID', async ({ page }, info) => {
  await goto(page, '/en/node/16086', info);
  await expect(page.locator('h1').first()).toContainText('#000000003');
  await expect(page.getByRole('link', { name: 'Previous dootrip', exact: true })).toHaveAttribute('href', /dootrip-000000002-/);
  await expect(page.getByRole('link', { name: 'Next dootrip', exact: true })).toHaveAttribute('href', /dootrip-000000004-/);
});
