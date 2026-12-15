import { test, expect, goto, fixtures } from './helpers';

test.describe('laptop manager', () => {
  test.use({ role: 'laptop' });
  test('can reach deletion for an unrelated device and from an editable device @responsive', async ({ page }, info) => {
    const device = fixtures(info).nodes['Laptop Main'];
    const confirmation = page.locator('form.node-dootronic-delete-form');
    expect((await goto(page, '/en/node/1829/delete', info)).status()).toBe(200);
    await expect(confirmation).toBeVisible();
    await goto(page, '/en/node/' + device.id + '/edit', info);
    const remove = page.locator('form .form-actions a[href*="/delete"]');
    await expect(remove).toBeVisible();
    await remove.click();
    await expect(confirmation).toBeVisible();
    await expect(page.locator('h1').first()).toContainText(device.title);
  });
  test('the role grants no deletion on trips or schools', async ({ page }, info) => {
    for (const id of [16086, fixtures(info).nodes.School.id]) {
      expect((await goto(page, '/en/node/' + id + '/delete', info)).status()).toBe(403);
    }
  });
});

for (const role of ['basic', 'anonymous'] as const) {
  test.describe(role, () => {
    test.use({ role });
    test('cannot delete the same unrelated device', async ({ page }, info) => {
      expect((await goto(page, '/en/node/1829/delete', info)).status()).toBe(403);
      await expect(page.locator('form.node-dootronic-delete-form')).toHaveCount(0);
    });
  });
}
