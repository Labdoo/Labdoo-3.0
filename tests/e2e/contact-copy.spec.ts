import { test, expect, goto, fixtures, stateDir } from './helpers';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import path from 'node:path';

test.use({ role: 'admin' });
for (const copy of [false, true]) {
  test(`personal contact form collects the message with copy=${copy} @responsive`, async ({page}, info) => {
    const token = 'contact-' + randomBytes(8).toString('hex');
    await goto(page, '/en/user/' + fixtures(info).accounts.basic.id + '/contact', info);
    const form = page.locator('form.contact-message-personal-form');
    await form.locator('input[name^=subject]').fill(token);
    await form.locator('textarea[name^=message]').fill('Local test ' + token);
    await form.locator('input[name=copy]').setChecked(copy);
    await form.getByRole('button', { name: 'Send message', exact: true }).click();
    await expect(page.locator('.messages--status')).toContainText('Your message has been sent.');
    const output = execFileSync('python3', [
      path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
      path.join(__dirname, 'support/contact-copy.php'),
    ], { encoding: 'utf8', env: { ...process.env, LABDOO_CONTACT_TOKEN: token } });
    expect(JSON.parse(output.split('CONTACT:')[1])).toEqual(copy
      ? ['contact_user_mail', 'contact_user_copy']
      : ['contact_user_mail']);
  });
}
