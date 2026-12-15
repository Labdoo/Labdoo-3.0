import { test, expect, goto } from './helpers';

test('wiki titles and links follow the filtered translation across interfaces @responsive', async ({ page }, info) => {
  for (const [ui, language, title, other] of [
    ['en', 'de', 'Information für Edoovillages (Schulen)', 'Information for Edoovillages (Schools)'],
    ['de', 'en', 'Information for Edoovillages (Schools)', 'Information für Edoovillages (Schulen)'],
  ]) {
    for (const path of ['wiki', 'wiki/search']) {
      await goto(page, '/' + ui + '/' + path + '?langcode_1=' + language, info);
      const table = page.locator('main table');
      const book = table.getByRole('link', { name: title, exact: true });
      await expect(book).toHaveCount(1);
      await expect(book).toHaveAttribute('href', new RegExp('^/' + language + '/'));
      await expect(table.getByRole('link', { name: other, exact: true })).toHaveCount(0);
    }
  }
});
