import { execFile } from 'node:child_process';
import path from 'node:path';
import { promisify } from 'node:util';
import { test, expect, goto, fixtures, stateDir, variant } from './helpers';

test.describe('Team membership boundaries', () => {
  test.use({ role: 'basic' });

  test('saved team links require current membership @responsive', async ({ page }, info) => {
    const team = fixtures(info).nodes.Team.id;
    const language = info.project.name === 'mobile' ? 'es' : 'en';
    const base = '/' + language;
    const links = [
      '/node/add/team_post?team_id=' + team,
      '/node/add/task_team?team_id=' + team,
      '/team-members/' + team,
      '/team-tasks/' + team,
    ];
    await goto(page, base + '/team/join/' + team, info);
    try {
      for (const link of links) {
        const response = await goto(page, base + link, info);
        expect(response.status(), link).toBe(200);
        if (link.includes('/node/add/')) {
          await expect(page.locator('main input[name="title[0][value]"]')).toBeVisible();
        }
      }
    } finally {
      await goto(page, base + '/team/leave/' + team, info);
    }
    for (const link of links) {
      const response = await goto(page, base + link, info);
      expect.soft(response.status(), link).toBe(403);
    }
    expect((await goto(page, base + '/team-wall/' + team, info)).status()).toBe(200);
  });

  test('a form opened before leaving cannot publish afterwards', async ({ page, context }, info) => {
    const team = fixtures(info).nodes.Team.id;
    const title = 'E2E expired team form ' + Date.now();
    const other = await context.newPage();
    await goto(page, '/en/team/join/' + team, info);
    try {
      await goto(page, '/en/node/add/team_post?team_id=' + team, info);
      await page.locator('main input[name="title[0][value]"]').fill(title);
    } finally {
      await goto(other, '/en/team/leave/' + team, info);
    }
    const submitted = page.waitForResponse(r => r.request().isNavigationRequest() && r.request().method() === 'POST');
    await page.locator('main [data-drupal-selector="edit-submit"]').first().press('Enter');
    expect((await submitted).status()).toBe(403);
    await goto(other, '/en/team-wall/' + team, info);
    await expect(other.locator('main')).not.toContainText(title);
  });

  test('a member can publish a conversation on the selected team wall', async ({ page }, info) => {
    const team = fixtures(info).nodes.Team.id;
    const title = 'E2E team conversation ' + Date.now();
    await goto(page, '/en/team/join/' + team, info);
    try {
      await goto(page, '/en/node/add/team_post?team_id=' + team, info);
      await page.locator('main input[name="title[0][value]"]').fill(title);
      await page.locator('main [data-drupal-selector="edit-submit"]').first().press('Enter');
      await expect(page.locator('main')).toContainText(title);
      await goto(page, '/en/team-wall/' + team, info);
      await expect(page.locator('main')).toContainText(title);
    } finally {
      await goto(page, '/en/team/leave/' + team, info);
      // The volunteer cannot delete posts. Only remove this isolated fixture.
      await promisify(execFile)('python3', [
        path.join(stateDir, '../tools/drush.py'), variant(info), 'php:eval',
        `$storage = \\Drupal::entityTypeManager()->getStorage('node');
        $posts = $storage->loadByProperties(['type' => 'team_post', 'title' => '${title}',
          'uid' => ${Number(fixtures(info).accounts.basic.id)}, 'field_team' => ${Number(team)}]);
        $storage->delete($posts);`,
      ]);
    }
  });

  test('creation requires a valid team and respects the Global Team restriction', async ({ page }, info) => {
    for (const type of ['team_post', 'task_team']) {
      for (const suffix of ['', '?team_id=0', '?team_id=24', '?team_id=' + fixtures(info).nodes['Team Post'].id]) {
        const path = '/en/node/add/' + type + suffix;
        expect.soft((await goto(page, path, info)).status(), path).toBe(403);
      }
    }
  });
});

test('anonymous visitors cannot open member actions', async ({ page }, info) => {
  const team = fixtures(info).nodes.Team.id;
  for (const link of ['/node/add/team_post?team_id=', '/node/add/task_team?team_id=', '/team-members/', '/team-tasks/']) {
    const response = await goto(page, '/en' + link + team, info);
    expect(response.status() === 403 || new URL(page.url()).pathname.endsWith('/user/login')).toBeTruthy();
  }
});
