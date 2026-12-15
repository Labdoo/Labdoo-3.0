import { test, expect, goto, fixtures, stateDir } from './helpers';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

function device(operation: 'create' | 'read' | 'cleanup') {
  const output = execFileSync('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.join(__dirname, 'support/related-device.php'),
  ], { encoding: 'utf8', env: { ...process.env, LABDOO_RELATED_OP: operation } });
  return JSON.parse(output.split('RELATED:')[1]);
}

test.use({ role: 'admin' });
test('school status change persists and deleting its target refreshes the previous device', async ({page}, info) => {
  test.setTimeout(120000);
  const target = device('create');
  const previous = '/en/node/' + target.previous;
  const next = page.getByRole('link', { name: 'Next dootronic', exact: true });
  let href: string | null = null;
  try {
    expect(target.access).toEqual([false, false, true, false]);
    await goto(page, '/en/related-dootronics/' + fixtures(info).nodes.School.id, info);
    const row = page.locator('main tbody tr').filter({ hasText: target.title });
    await row.locator('input[type=checkbox]').check();
    await page.locator('main select[name=action]').selectOption({ label: 'Change dootronic status' });
    await page.getByRole('button', { name: /Apply to selected items/i }).click();
    const status = page.locator('main select[name*="status"]');
    await status.selectOption('S3');
    await page.locator('main').getByRole('button', { name: 'Apply', exact: true }).click();
    await expect(page.locator('main table tbody')).toContainText(target.title, { timeout: 30000 });
    expect(device('read').status).toBe('S3');
    await goto(page, previous, info);
    href = await next.getAttribute('href');
    await next.click();
    await expect(page.locator('h1').first()).toContainText(target.title);
  } finally {
    device('cleanup');
  }
  await goto(page, previous, info);
  await expect(next).not.toHaveAttribute('href', href!);
  await next.click();
  await expect(page.locator('h1').first()).toHaveText(/\d{9}/);
});
