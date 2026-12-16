import { test, expect, fixtures, goto, covers } from './helpers';

test('pagination keeps numbers and arrows visible without button backgrounds @responsive', async ({ page }, info) => {
  await goto(page, '/en/content/dootrips-dashboard?page=9', info);
  const pager = page.locator('main .pager').first();
  await expect(pager.locator('.pager__link.is-active')).toContainText('10');
  for (const kind of ['first', 'previous', 'number', 'active', 'next', 'last']) {
    const link = pager.locator(`.pager__item--${kind} a`).first();
    await expect(link).toBeVisible();
    const checkAppearance = async () => {
      const style = await link.evaluate(el => {
        const css = getComputedStyle(el);
        const icon = getComputedStyle(el, el.closest('.pager__item--previous, .pager__item--first') ? '::before' : '::after');
        return { background: css.backgroundColor, color: css.color, arrow: icon.backgroundImage !== 'none' || icon.maskImage !== 'none' };
      });
      expect(style.background).toBe('rgba(0, 0, 0, 0)');
      expect(style.color).not.toBe('rgb(255, 255, 255)');
      if (kind !== 'number' && kind !== 'active') expect(style.arrow).toBe(true);
    };
    await checkAppearance();
    await link.hover();
    await checkAppearance();
    await link.focus();
    await expect(link).toBeFocused();
    await checkAppearance();
  }
  await pager.locator('.pager__item--next a').press('Enter');
  await expect(pager.locator('.pager__link.is-active')).toContainText('11');
});

test('the breadcrumb shows the dashboard title and contains long titles @responsive', async ({ page }, info) => {
  await goto(page, '/en/content/dootrips-dashboard', info);
  const title = page.locator('.ldn-breadcrumb .breadcrumb__text');
  await expect(title).toHaveText('Dootrips Dashboard');
  expect(await title.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
  const list = page.locator('.ldn-breadcrumb .breadcrumb__list');
  const separators = await list.evaluate(el => {
    const [home, current] = el.children;
    return [getComputedStyle(home, '::after'), getComputedStyle(current, '::before')]
      .filter(style => style.display !== 'none' && style.content !== 'none').length;
  });
  expect(separators).toBe(1);
  await title.evaluate(el => { el.textContent = 'A long project title '.repeat(10); });
  expect(await list.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
  await expect(title).toHaveCSS('text-overflow', 'ellipsis');
});

test('hub chart renders six distinct status series', covers('hub-node-chart'), async ({ page }, info) => {
  await goto(page, fixtures(info).nodes['Hub Alpha'].path, info);
  const chart = page.locator('#block-hub-node-chart');
  await expect(chart.locator('canvas')).toBeVisible();
  const labels = await chart.locator('canvas').evaluate((canvas: any) => {
    const instance = (window as any).Chart?.getChart(canvas);
    return instance?.data.datasets.map((dataset: any) => dataset.label);
  });
  expect(labels).toEqual(['Needed', 'Tagged', 'In transit', 'Delivered (working)', 'Delivered (broken)', 'Recycled']);
});
for (const [name, path, count] of [['dootronics', 'dootronics', 7], ['dootrips', 'dootrips', 7], ['hubs', 'hubs', 8], ['schools', 'edoovillages', 9]] as const) {
  test(`${name} download button leaves space above the table @responsive`, async ({ page }, info) => {
    await goto(page, `/en/content/${path}-dashboard`, info);
    const download = page.locator('main .view-header a[href*="/export/csv/"]');
    const table = page.locator('main .ldn-table-scroll').first();
    await expect(download).toBeVisible();
    await expect(table).toBeVisible();
    const button = (await download.boundingBox())!;
    expect((await table.boundingBox())!.y - button.y - button.height).toBeGreaterThanOrEqual(16);
  });

  test(`${name} dashboard exposes sortable columns and executes both sort directions`, covers('dashboard-sortable-columns'), async ({ page }, info) => {
    test.setTimeout(120000);
    await goto(page, `/en/content/${path}-dashboard`, info);
    const table = page.locator('main .view table').first();
    await expect(table).toBeVisible();
    const links = table.locator('thead th a[href*="order="]');
    await expect(links).toHaveCount(count);
    const dashboardUrl = page.url();
    const urls = await links.evaluateAll(es => es.map(e => (e as HTMLAnchorElement).getAttribute('href')!));
    for (const url of urls) {
      expect((await goto(page, new URL(url, dashboardUrl).href, info)).status()).toBe(200);
      const order = new URL(url, page.url()).searchParams.get('order')!;
      const active = table.locator('thead th a[href*="order="]').filter({ hasText: await table.locator('thead th a[href*="order="]').evaluateAll((es, order) => es.find(e => new URL((e as HTMLAnchorElement).href).searchParams.get('order') === order)?.textContent || 'MISSING', order) }).first();
      const before = new URL(page.url()).searchParams.get('sort');
      await active.click();
      expect(new URL(page.url()).searchParams.get('sort')).not.toBe(before);
      await expect(table).toBeVisible();
    }
  });
}
