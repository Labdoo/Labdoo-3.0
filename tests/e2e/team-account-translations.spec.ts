import { expect, fixtures, goto, test } from './helpers';

test.describe('Team membership', () => {
  test.use({ role: 'basic' });

  test('Spanish team actions and status messages @responsive', async ({ page }, info) => {
    const team = fixtures(info).nodes.Team.id;
    const actions = page.locator('#block-team-actions');
    await goto(page, '/es/team/join/' + team, info);
    try {
      await expect(page.locator('.messages--status')).toContainText('Te has unido al equipo.');
      await expect(actions).toContainText('Todos los equipos');
      await expect(actions).toContainText('Ver tareas');
      await expect(actions).not.toContainText('Editar este equipo');
    } finally {
      await goto(page, '/es/team/leave/' + team, info);
    }
    await expect(page.locator('.messages--status')).toContainText('Has salido del equipo.');
  });
});

test.describe('Administrative actions', () => {
  test.use({ role: 'superadmin' });

  test('Labdoo settings use Spanish menu and page titles @responsive', async ({ page }, info) => {
    await goto(page, '/es/admin/config/regional', info);
    await expect(page.locator('main')).toContainText('Traducciones de Labdoo');
    await expect(page.locator('main')).toContainText('Traduce los textos de la interfaz con los agentes configurados');
    await goto(page, '/es/admin/appearance/labdoo-next/palettes', info);
    await expect(page).toHaveTitle(/^Paletas de colores de Labdoo Next/);
  });

  test('Team edit link follows the interface language @responsive', async ({ page }, info) => {
    const team = fixtures(info).nodes.Team.id;
    for (const [language, label] of [['es', 'Editar este equipo'], ['en', 'Edit this team']]) {
      await goto(page, '/' + language + '/node/' + team, info);
      await expect(page.locator('#block-team-actions a[href*="/edit"]')).toHaveText(label);
    }
  });

  test('Catalan role tab and getting started dashboard @responsive', async ({ page }, info) => {
    const account = fixtures(info).accounts.basic;
    await goto(page, '/ca/user/' + account.id + '/dashboard?page=9', info);
    await expect(page.locator('.ldn-section-label')).toHaveText('El nostre impacte col·lectiu');
    await expect(page.locator('.ldn-metrics__more')).toContainText('Veure mètriques avançades');
    await expect(page.locator('a[href$="/edit-roles"]').first()).toHaveText('Editar rols');
    const dashboard = page.locator('.user-dashboard');
    await expect(dashboard.locator('h2')).toContainText(account.name);
    await expect(dashboard).not.toContainText('Welcome,');
    await expect(dashboard.locator('.title')).toContainText('En aquesta pàgina');
    await expect(dashboard.locator('.subtitle')).toHaveText(['Tasques habituals:', 'Tasques més avançades:']);
    await expect(dashboard.locator('a')).toHaveCount(13);
    await expect(dashboard).not.toContainText('I want to');
    await goto(page, '/en/user/' + account.id + '/dashboard', info);
    await expect(page.locator('a[href$="/edit-roles"]').first()).toHaveText('Edit roles');
    await expect(dashboard.locator('h2')).toHaveText('Welcome, ' + account.name + '!');
  });
});
