import { test, expect, goto, fixtures } from './helpers';

for (const role of ['anonymous', 'basic', 'superadmin'] as const) {
  test.describe(`Team post author as ${role}`, () => {
    test.use({ role });
    test('only shows a populated author card @responsive', async ({ page }, info) => {
      await goto(page, `/en/node/${fixtures(info).nodes['Team Post'].id}`, info);
      const meta = page.locator('.node--type-team-post > .node__meta');
      await expect(meta.locator('.node__submitted')).toBeVisible();
      const profile = meta.locator('article.profile');
      const link = profile.locator('a[href*="/masquerade"]');
      if (role === 'superadmin') {
        await expect(link).toBeVisible();
      } else {
        await expect(link).toHaveCount(0);
        await expect(profile).toBeHidden();
      }
      await meta.screenshot({ path: info.outputPath('team-author.png') });
    });
  });
}
