import { test, expect, goto, fixtures } from './helpers';

test('anonymous subscription returns through login to the same team @responsive', async ({ page }, info) => {
  const { nodes, accounts } = fixtures(info);
  const team = nodes.Team.id;
  await goto(page, '/es/team-wall/' + team, info);
  const decline = page.getByRole('button', { name: 'No, gracias', exact: true });
  if (await decline.isVisible()) await decline.click();
  const link = page.locator('#block-team-actions a[href*="/user/login"][href*="join_team="]');
  await expect(link).toHaveText('Suscribirse al equipo');
  const login = new URL(await link.getAttribute('href') || '', page.url());
  expect(login.searchParams.get('join_team')).toBe(String(team));
  const toggle = page.locator('#block-team-actions .block-actions-toggle');
  if (await toggle.isVisible() && !(await toggle.getAttribute('class'))?.includes('is-active')) {
    await toggle.click();
  }
  await link.click();
  const form = page.locator('.user-login-form');
  await form.locator('[name=name]').fill(accounts.basic.name);
  await form.locator('[name=pass]').fill(accounts.basic.password);
  await form.locator('[type=submit]').first().click();
  try {
    await expect(page).toHaveURL(new RegExp('/es/team-wall/' + team + '$'));
    await expect(page.locator('#block-team-actions a[href*="/team/leave/"]')).toHaveText('Salir del equipo');
  } finally {
    await goto(page, '/es/team/leave/' + team, info);
  }
});

for (const role of ['anonymous', 'basic', 'school', 'admin'] as const) {
  test.describe(role, () => {
    test.use({ role });
    test('related devices remain readable and actions require school access', async ({ page }, info) => {
      const { nodes } = fixtures(info);
      await goto(page, '/en/related-dootronics/' + nodes.School.id, info);
      await expect(page.locator('main table tbody')).toContainText(nodes['Laptop Second'].title);
      const actions = page.locator('main select[name=action]');
      if (role === 'admin') {
        await expect(actions).toBeVisible();
        await expect(page.locator('main tbody input[type=checkbox]').first()).toBeVisible();
      } else {
        await expect(actions).toHaveCount(0);
        await expect(page.locator('main tbody input[type=checkbox]')).toHaveCount(0);
      }
    });
  });
}

test.describe('member', () => {
  test.use({ role: 'basic' });
  test('metrics retain the language and user across all five links @responsive', async ({ page }, info) => {
    const id = fixtures(info).accounts.basic.id;
    await goto(page, '/es/user/' + id + '/metrics', info);
    const metrics = page.locator('.user-metrics');
    await expect(metrics).toContainText('Mis contribuciones');
    await expect(metrics).toContainText('Mi ahorro de huella de carbono**');
    const links = metrics.locator('a[href*="u="]');
    await expect(links).toHaveCount(5);
    for (const link of await links.all()) {
      const url = new URL(await link.getAttribute('href') || '', page.url());
      expect(url.pathname.startsWith('/es/')).toBe(true);
      expect(url.searchParams.get('u')).toBe(String(id));
    }
  });

  test('follow and unfollow refresh immediately, with no pickup action', async ({ page }, info) => {
    const device = fixtures(info).nodes['Laptop Main'];
    await goto(page, device.path, info);
    const panel = page.locator('#block-dootronics-actions');
    const follow = panel.getByText('Follow this dootronic', { exact: true });
    const unfollow = panel.getByText('Unfollow this dootronic', { exact: true });
    await expect(panel).not.toContainText('Pick me up');
    if (await unfollow.count()) await unfollow.click();
    await follow.click();
    await expect(unfollow).toBeVisible();
    await unfollow.click();
    await expect(follow).toBeVisible();
  });
});

test.describe('laptop manager', () => {
  test.use({ role: 'laptop' });
  test('the assigned role appears under current roles', async ({ page }, info) => {
    await goto(page, '/en/user/' + fixtures(info).accounts.laptop.id + '/roles', info);
    await expect(page.locator('.user-my-roles table').first()).toContainText('Laptop manager');
  });
});
