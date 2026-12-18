import { test, expect, goto } from './helpers';

for (const role of ['superadmin', 'basic', 'anonymous'] as const) {
  test.describe('Stylesheets for ' + role, () => {
    test.use({ role });

    for (const path of ['/en/content/dootrips-dashboard?page=9', '/es/node/749']) {
      test('Drupal rebuilds CSS without session cookies on ' + path + ' @responsive', async ({ page, playwright, baseURL }, info) => {
        // Static requests through CloudFront do not carry the page session.
        const cdn = await playwright.request.newContext({ baseURL, storageState: { cookies: [], origins: [] } });
        try {
          const response = await goto(page, path, info);
          expect(response.status()).toBe(200);
          const links = await page.locator('link[rel="stylesheet"]').evaluateAll(nodes =>
            nodes.map(node => (node as HTMLLinkElement).href));
          const styles = links.map(href => new URL(href)).filter(url =>
            url.origin === new URL(page.url()).origin && url.pathname.includes('/files/css/css_'));
          expect(styles.length).toBeGreaterThan(0);
          let design = false;
          for (const url of styles) {
            // A stale hash forces Drupal to reconstruct the group even if a
            // previous browser already saved the real file on disk.
            const stale = new URL(url);
            stale.pathname = stale.pathname.replace(/css_[\w-]+\.css$/, 'css_' + '0'.repeat(43) + '.css');
            expect(stale.pathname).not.toBe(url.pathname);
            const rebuilt = await cdn.get(stale.href, { maxRedirects: 0 });
            expect(rebuilt.headers()['x-labdoo-e2e']).toBe('integration');
            expect(rebuilt.headers()['x-labdoo-e2e-root']).toBe(response.headers()['x-labdoo-e2e-root']);
            expect(rebuilt.status(), url.search).toBe(301);
            expect(new URL(rebuilt.headers().location, url).href, url.search).toBe(url.href);
            const file = await cdn.get(url.href, { maxRedirects: 0 });
            expect(file.status()).toBe(200);
            expect(file.headers()['content-type']).toMatch(/^text\/css\b/);
            if ((await file.text()).includes('.ldn-header')) design = true;
          }
          expect(design).toBe(true);
          expect(await page.locator('.ldn-brand img').evaluate(img => img.getBoundingClientRect().width)).toBeLessThan(250);
          await expect(page.locator('body')).toHaveClass(/labdoo-next/);
          if (role === 'basic') await expect(page.locator('body')).toHaveClass(/user-logged-in/);
          if (role === 'superadmin') await expect(page.locator('#toolbar-administration')).toHaveCount(1);
          if (role === 'anonymous') await expect(page.locator('#toolbar-administration')).toHaveCount(0);
        } finally {
          await cdn.dispose();
        }
      });
    }
  });
}
