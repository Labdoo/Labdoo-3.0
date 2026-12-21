import { test, expect, goto, fixtures } from './helpers';

test('printing a chapter includes its book in reading order without navigation @responsive', async ({ page }, info) => {
  const { Book, Alpha, Zulu, 'Other Book': other } = fixtures(info).wiki;
  await goto(page, Alpha.path, info);
  const print = page.getByRole('link', { name: 'Printer-friendly version', exact: true });
  const href = await print.getAttribute('href');
  expect(href).toBe('/en/wiki/book/export/html/' + Alpha.id);
  expect((await goto(page, href!, info)).status()).toBe(200);
  await expect(page.locator('article > h1')).toHaveText([Book.title, Alpha.title, Zulu.title]);
  await expect(page.locator('article h2')).toHaveCount(3);
  await expect(page.locator('body')).not.toContainText(other.title);
  await expect(page.locator('.ldn-header, .wiki-sequential-navigation')).toHaveCount(0);
  await expect(page.locator('html')).toHaveAttribute('lang', 'en');
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('article > h1').last()).toBeVisible();
});

test('the German wiki book uses its translated print link and chapters', async ({ page }, info) => {
  await goto(page, '/de/content/information-fuer-edoovillages-schulen', info);
  const print = page.getByRole('link', { name: 'Druckversion', exact: true });
  await expect(print).toHaveAttribute('href', '/de/wiki/book/export/html/12');
  await print.click();
  await expect(page.locator('article > h1').first()).toHaveText('Information für Edoovillages (Schulen)');
  expect(await page.locator('article').count()).toBeGreaterThan(1);
  await expect(page.locator('html')).toHaveAttribute('lang', 'de');
});

test('print preview switches between one page, its subtree and the full book @responsive', async ({ page }, info) => {
  const { Book, Alpha, Zulu } = fixtures(info).wiki;
  const titles = page.locator('article > h1');
  await goto(page, '/en/wiki/book/export/html/' + Alpha.id, info);
  await page.getByRole('link', { name: 'This chapter and its subpages' }).click();
  await expect(titles).toHaveText([Alpha.title]);
  await page.getByRole('link', { name: 'Whole book' }).click();
  await expect(titles).toHaveText([Book.title, Alpha.title, Zulu.title]);
  await goto(page, '/en/wiki/book/export/html/' + Book.id, info);
  await page.getByRole('link', { name: 'This page only' }).click();
  await expect(titles).toHaveText([Book.title]);
  await expect(page.locator('article h2')).toHaveCount(1);
  await page.getByRole('link', { name: 'This chapter and its subpages' }).click();
  await expect(titles).toHaveText([Book.title, Alpha.title, Zulu.title]);
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('nav')).toBeHidden();
  await expect(titles.last()).toBeVisible();
});

test('the German print preview can show just one page', async ({ page }, info) => {
  await goto(page, '/de/wiki/book/export/html/12', info);
  await page.getByRole('link', { name: 'Nur diese Seite' }).click();
  await expect(page.locator('article > h1')).toHaveText(['Information für Edoovillages (Schulen)']);
});

test('Lernsoftware can be printed separately from its parent book @responsive', async ({ page }, info) => {
  await goto(page, '/de/content/lernsoftware', info);
  await page.getByRole('link', { name: 'Druckversion', exact: true }).click();
  await page.getByRole('link', { name: 'Nur diese Seite' }).click();
  await expect(page.locator('article > h1')).toHaveText(['Lernsoftware']);
  await expect(page.locator('nav [aria-current="page"]')).toHaveText('Nur diese Seite');
  await page.reload();
  await expect(page.locator('article > h1')).toHaveText(['Lernsoftware']);
  await page.getByRole('link', { name: 'Ganzes Buch' }).click();
  await expect(page.locator('article > h1').first()).toHaveText('Information für Edoovillages (Schulen)');
});
