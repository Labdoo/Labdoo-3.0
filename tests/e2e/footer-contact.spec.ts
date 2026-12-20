import { test, expect, goto } from './helpers';

for (const language of ['en', 'es']) {
  test(`footer opens the contact webform in ${language} and uses HTTPS for the license @responsive`, async ({ page }, info) => {
    await goto(page, '/' + language + '/node/16086', info);
    const decline = page.getByRole('button', { name: 'No, gracias', exact: true });
    if (await decline.isVisible()) await decline.click();
    const footer = page.locator('.menu--footer-right');
    await expect(footer.locator('a[href*="creativecommons.org"]')).toHaveAttribute('href', 'https://creativecommons.org/licenses/by-sa/3.0/');
    for (const slug of ['values-and-philosophy', 'glits-good-labdoo-habits', 'faq', 'source-code-development-team', 'terms-and-conditions']) {
      await expect(page.locator(`.menu--footer-left a[href="/en/content/${slug}"], .menu--footer-middle a[href="/en/content/${slug}"]`)).toHaveCount(1);
    }
    const contact = footer.locator('a[href*="/contact"]');
    await expect(contact).toHaveAttribute('href', '/' + language + '/content/contact-labdoo');
    await contact.click();
    await expect(page.locator('form.webform-submission-contact-labdoo-add-form')).toBeVisible();
  });
}
