import { test, expect, goto, fixtures } from './helpers';

const translations = '/admin/config/regional/labdoo-translations';
const models = translations + '/models';
const quotes = '/admin/content/education-quotes';

test.describe('Configuration navigation', () => {
  test.use({ role: 'superadmin' });

  for (const [language, menu, title, quote] of [
    ['en', 'AI translations', 'Translation models', 'Education quotes'],
    ['es', 'Traducciones con IA', 'Modelos de traducción', 'Frases inspiradoras'],
  ]) {
    test(`administrative destinations in ${language} @responsive`, async ({ page }, info) => {
      const prefix = '/' + language;
      await goto(page, prefix + '/user/' + fixtures(info).accounts.basic.id, info);
      await expect(page.locator('.action-links a[href*="education-quotes"]')).toHaveCount(0);
      const entry = page.locator('.ldn-navigation a[href$="' + translations + '"]');
      await expect(entry).toHaveText(menu);
      await expect(entry).toHaveAttribute('href', prefix + translations);
      await goto(page, prefix + '/admin/config/user-interface', info);
      await expect(page.locator('main a[href$="' + quotes + '"]').first()).toHaveText(quote);
      await goto(page, prefix + translations, info);
      const link = page.locator('form#labdoo-translation-jobs a[href$="' + models + '"]');
      await expect(link).toHaveText(title);
      await link.click();
      await expect(page).toHaveURL(new RegExp(prefix + models + '$'));
      await expect(page.locator('h1').first()).toHaveText(title);
      await expect(page.locator('main')).toContainText('labdoo_translation_agents');
      await expect(page.locator('main a[href$="' + translations + '"]').last()).toHaveText(menu);
    });
  }
});

test.describe('Restricted translation navigation', () => {
  test.use({ role: 'basic' });
  test('private model information stays restricted @responsive', async ({ page }, info) => {
    await goto(page, '/en/user/' + fixtures(info).accounts.basic.id, info);
    await expect(page.locator('.ldn-navigation a[href$="' + translations + '"]')).toHaveCount(0);
    expect((await goto(page, '/en' + models, info)).status()).toBe(403);
  });
});
