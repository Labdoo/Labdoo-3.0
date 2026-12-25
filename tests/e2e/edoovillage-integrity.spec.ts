import { test, expect, goto, stateDir } from './helpers';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import path from 'node:path';

async function run(op: string) {
  const { stdout } = await promisify(execFile)('python3', [path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script', path.join(__dirname, 'support/edoovillage-integrity.php')], { env: { ...process.env, LABDOO_PROGRAM_TEST_OP: op } });
  return JSON.parse(stdout.split('PROGRAM_JSON:')[1].trim());
}
async function follow(page: any, label: string) {
  const toggle = page.locator('.block-edoovillage-actions-block-block .block-actions-toggle');
  if (await toggle.isVisible() && !(await toggle.getAttribute('class'))?.includes('is-active')) await toggle.click();
  await page.locator('.action a').filter({ hasText: label }).click();
}
test('school numbering and next/previous update immediately after cloning @responsive', async ({ page }, info) => {
  await page.context().addCookies([{ name: 'cookie-agreed', value: '0', url: 'http://127.0.0.1:18381' }]);
  const before = await run('before');
  const expected = Math.max(before.maximum + 1, before.minimum);
  const last = `/en/node/${before.last_nid}`;
  // Warm both ends of the circular navigation before appending the clone.
  await goto(page, last, info);
  const lastUrl = page.url();
  await follow(page, 'Next edoovillage');
  await expect(page).not.toHaveURL(lastUrl);
  const firstUrl = page.url();

  const fixture = await run('create');
  try {
    expect(fixture.number).toBe(expected);
    expect(fixture.title_length).toBeLessThanOrEqual(255);
    await goto(page, last, info);
    await follow(page, 'Next edoovillage');
    await expect(page.locator('h1').first()).toContainText(`Edoovillage #${expected} - Germany, Bonn:`);
    await follow(page, 'Next edoovillage');
    await expect(page).toHaveURL(firstUrl);
    await follow(page, 'Previous edoovillage');
    await expect(page.locator('h1').first()).toContainText(`Edoovillage #${expected} - Germany, Bonn:`);
  }
  finally {
    await run('cleanup');
  }
  await goto(page, last, info);
  await follow(page, 'Next edoovillage');
  await expect(page).toHaveURL(firstUrl);
});
