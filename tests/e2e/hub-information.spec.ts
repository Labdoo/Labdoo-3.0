import { test, expect, goto } from './helpers';

test('the migrated hub introduction displays formatted text @responsive', async ({ page }, info) => {
  await goto(page, '/en/content/labdooorg-deutschland', info);
  const about = page.locator('main .field--name-field-branches-information');
  await expect(about.locator('strong').first()).toContainText('interaktive Karte');
  await expect(about).not.toContainText('<strong>');
});

test.describe('hub editor', () => {
  test.use({ role: 'admin' });
  test('the hub introduction supports bold and links', async ({ page }, info) => {
    await goto(page, '/en/node/115549/edit', info);
    const editor = page.locator('.field--name-field-branches-information .ck-editor');
    await expect(editor.locator('.ck-content strong').first()).toContainText('interaktive Karte');
    await expect(editor.locator('button[data-cke-tooltip-text^="Bold"]')).toHaveCount(1);
    await expect(editor.locator('button[data-cke-tooltip-text^="Link"]')).toHaveCount(1);
  });
});
