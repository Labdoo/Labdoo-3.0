import { test, expect, goto, fixtures, stateDir, networkGuard } from './helpers';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import path from 'node:path';

const panel = '/admin/content/education-quotes';
function builder(operation: 'grant' | 'restore' | 'empty') {
  execFileSync('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.join(__dirname, 'support/quote-builder.php'),
  ], { env: { ...process.env, LABDOO_QUOTE_FIXTURE: operation } });
}

test('anonymous visitors cannot manage quotes', async ({ page }, info) => {
  expect((await goto(page, '/en' + panel, info)).status()).toBe(403);
});

test.describe('Site builder quote management', () => {
  test.use({ role: 'basic' });
  test('publish, translate, edit and withdraw a header quote @responsive', async ({ page, browser, baseURL }, info) => {
    test.setTimeout(120000);
    const url = '/en' + panel;
    expect((await goto(page, url, info)).status()).toBe(403);
    const visitor = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
    await networkGuard(visitor);
    const publicPage = await visitor.newPage();
    const author = 'E2E ' + randomBytes(8).toString('hex');
    const text = 'Read & learn </script><b>every day</b>';
    const catalog = async (lang: string) => {
      await goto(publicPage, '/' + lang + '/node/749', info);
      return publicPage.evaluate(() => Array.from((window as any).labdooEducationQuoteCatalogs.values())[0] as any[]);
    };
    expect((await catalog('en')).length).toBeGreaterThanOrEqual(6);
    await catalog('es');
    builder('grant');
    try {
      await goto(page, '/en/user/' + fixtures(info).accounts.basic.id, info);
      await expect(page.locator('.action-links a[href*="education-quotes"]')).toHaveCount(0);
      expect((await goto(page, url, info)).status()).toBe(200);
      const form = page.locator('form.labdoo-quote-form');
      const save = form.locator('[data-drupal-selector="edit-submit"]');
      const row = form.getByRole('row').filter({ hasText: author });
      await form.locator('[name=author]').fill(author);
      await form.locator('[name="texts[en]"]').fill(text);
      await form.locator('[name=source]').fill('http://example.org/book');
      await save.click();
      await expect(page.locator('.messages--error')).toContainText('HTTPS');
      await form.locator('[name=source]').fill('https://example.org/book');
      await save.click();
      await expect(row).toContainText(text);
      const entry = (await catalog('en')).find(q => q.author === author);
      expect(entry).toMatchObject({ text, source: 'https://example.org/book' });
      expect((await catalog('es')).some(q => q.author === author)).toBe(false);
      const edit = row.getByRole('link', { name: 'Edit', exact: true });
      const editPath = (await edit.getAttribute('href'))!;
      expect((await goto(publicPage, editPath, info)).status()).toBe(403);
      expect((await goto(publicPage, editPath + '/delete', info)).status()).toBe(403);
      await edit.click();
      await form.locator('details.translations summary').click();
      await form.locator('[name="texts[es]"]').fill('Aprender cada día');
      await save.click();
      expect((await catalog('es')).find(q => q.id === entry.id)?.text).toBe('Aprender cada día');
      await edit.click();
      await form.locator('[name=published]').uncheck();
      await save.click();
      await expect(row).toContainText('Unpublished');
      for (const lang of ['en', 'es']) {
        expect((await catalog(lang)).some(q => q.id === entry.id)).toBe(false);
      }
      await row.getByRole('link', { name: 'Delete', exact: true }).click();
      await page.locator('form.confirmation input[type=submit]').click();
      await expect(form).toBeVisible();
      await expect(row).toHaveCount(0);
    }
    finally {
      builder('restore');
      await visitor.close();
    }
    expect((await goto(page, url, info)).status()).toBe(403);
  });

  test('edit and discard original quotes, including the last one @responsive', async ({ page, browser, baseURL }, info) => {
    test.setTimeout(120000);
    const visitor = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
    await networkGuard(visitor);
    const publicPage = await visitor.newPage();
    const catalog = async (lang: string) => {
      await goto(publicPage, '/' + lang + '/node/749', info);
      return publicPage.evaluate(() => Array.from((window as any).labdooEducationQuoteCatalogs.values())[0] as any[]);
    };
    const url = '/en' + panel;
    builder('grant');
    try {
      await goto(page, '/es' + panel, info);
      await expect(page.getByRole('button', { name: 'Guardar frase', exact: true })).toBeVisible();
      await goto(page, url, info);
      const form = page.locator('form.labdoo-quote-form');
      const save = form.locator('[data-drupal-selector="edit-submit"]');
      const original = form.getByRole('row').filter({ hasText: 'Nelson Mandela' });
      await original.getByRole('link', { name: 'Edit', exact: true }).click();
      await form.locator('[name="texts[en]"]').fill('Updated original quote');
      await save.click();
      expect((await catalog('en')).find(q => q.id === 'mandela')?.text).toBe('Updated original quote');
      expect((await catalog('es')).find(q => q.id === 'mandela')?.text).not.toBe('Updated original quote');
      builder('empty');
      await goto(page, url, info);
      expect((await catalog('en')).map(q => q.id)).toEqual(['mandela']);
      await original.getByRole('link', { name: 'Delete', exact: true }).click();
      await page.locator('form.confirmation input[type=submit]').click();
      await expect(form).toBeVisible();
      await expect(original).toHaveCount(0);
      await goto(publicPage, '/en/node/749', info);
      await expect(publicPage.locator('.labdoo-quote, .ldn-quote')).toHaveCount(0);
      const response = await publicPage.request.get('/en/labdoo/education-quote/en');
      expect((await response.json()).quote).toBeNull();
    }
    finally {
      builder('restore');
      await visitor.close();
    }
    expect((await goto(page, url, info)).status()).toBe(403);
  });
});
