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
