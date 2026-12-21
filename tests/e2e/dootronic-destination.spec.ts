import { test, expect, goto, fixtures } from './helpers';

test.use({ role: 'admin' });

test('the project field follows device status on add and edit @responsive', async ({ page }, info) => {
  for (const path of ['/de/node/add/dootronic', '/en/node/' + fixtures(info).nodes['Laptop Main'].id + '/edit']) {
    await goto(page, path, info);
    const status = page.locator('select[name="field_dootronic_status"]');
    const project = page.locator('input[name^="field_edoovillage_destination["]').first();
    await status.selectOption('S3');
    await expect(project).toBeVisible();
    const previous = await project.inputValue();
    for (const value of ['S2', 'S0', 'S1']) {
      await status.selectOption(value);
      await expect(project).toBeHidden();
    }
    await status.selectOption('S3');
    await expect(project).toBeVisible();
    await expect(project).toHaveValue(previous);
  }
});

test.describe('registered users', () => {
  test.use({ role: 'basic' });
  test('a volunteer tagging a device does not see a project at S2 @responsive', async ({ page }, info) => {
    await goto(page, '/de/node/add/dootronic', info);
    const status = page.locator('select[name="field_dootronic_status"]');
    await status.selectOption('S2');
    const project = page.locator('.field--name-field-edoovillage-destination');
    await expect(project).toBeHidden();
    await status.selectOption('S3');
    await expect(project).toBeVisible();
  });
});
