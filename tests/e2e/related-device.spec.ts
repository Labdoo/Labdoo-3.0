import { test, expect, goto, fixtures, stateDir, authPath, variant, networkGuard } from './helpers';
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
    const saved = device('read');
    expect(saved.status).toBe('S3');
    expect(saved.vid).not.toEqual(target.vid);
    expect(saved.author).toEqual(fixtures(info).accounts.admin.id);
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

test('bulk update without coordinates appears in both activity lists and a manager can revert it', async ({page, browser, baseURL}, info) => {
  test.setTimeout(120000);
  const target = device('create');
  try {
    expect(device('read').located).toBe(false);
    await goto(page, '/en/update-dootronics', info);
    const buffer = Buffer.from(JSON.stringify([{labdoo_id: target.title, state: 'S5'}]));
    await page.locator('input[type=file]').setInputFiles({name: 'no-location.json', mimeType: 'application/json', buffer});
    await expect(page.locator('main')).toContainText(/no-location(?:_\d+)?\.json/);
    await page.locator('[name=edoovillage_only]').check();
    await page.locator('main').getByRole('button', {name: 'Upload and execute', exact: true}).click();
    await expect(page.locator('.messages--status')).toContainText(target.title);
    const saved = device('read');
    expect(saved.status).toBe('S5');
    expect(saved.located).toBe(false);
    for (const suffix of ['', '?mine=1']) {
      await goto(page, '/en/actions' + suffix, info);
      await expect(page.locator(`main a[href$="/node/${target.id}"]`).filter({hasText: target.title + ' was updated'})).toHaveCount(1);
    }
    for (const role of ['basic', 'laptop'] as const) {
      const context = await browser.newContext({baseURL, storageState: authPath(variant(info), role)});
      try {
        await networkGuard(context);
        const actor = await context.newPage();
        const history = '/en/node/' + target.id + '/revisions';
        await goto(actor, history, info);
        const revert = history + '/' + target.vid + '/revert';
        await expect(actor.locator('main a[href$="/revert"]')).toHaveCount(role === 'laptop' ? 1 : 0);
        await expect(actor.locator('main a[href$="/delete"]')).toHaveCount(0);
        expect((await goto(actor, history + '/' + saved.vid + '/revert', info)).status()).toBe(403);
        expect((await goto(actor, revert, info)).status()).toBe(role === 'laptop' ? 200 : 403);
        if (role === 'laptop') {
          await actor.locator('main form [type=submit]').first().click();
          await expect(actor.locator('.messages--status')).toContainText('reverted');
          expect(device('read').status).toBe('S2');
        }
      } finally {
        await context.close();
      }
    }
  } finally {
    device('cleanup');
  }
});
