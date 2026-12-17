import { execFile } from 'node:child_process';
import path from 'node:path';
import { promisify } from 'node:util';
import { authPath, expect, goto, networkGuard, stateDir, test, variant } from './helpers';

type Fixture = {
  id: number;
  uuid: string;
  revision: number;
  published: boolean;
  ownerCanViewDrafts: boolean;
  title: string;
};

async function change(op: 'create' | 'unpublish' | 'cleanup', seed: string, node?: Fixture): Promise<Fixture> {
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.join(__dirname, 'support/node-publication.php'),
  ], {
    timeout: 30000,
    env: {
      ...process.env,
      LABDOO_PUBLICATION_OP: op, LABDOO_PUBLICATION_SEED: seed,
      LABDOO_PUBLICATION_ID: String(node?.id ?? ''), LABDOO_PUBLICATION_UUID: node?.uuid,
    },
  });
  if (op === 'cleanup') return node!;
  return JSON.parse(stdout.split('PUBLICATION_JSON:')[1].split('\n')[0]);
}

for (const seed of ['Trip', 'School', 'Laptop Main', 'Hub Alpha']) {
  test(`${seed} respects publication changes across cached pages and roles`, async ({ page, browser, baseURL }, info) => {
    test.setTimeout(120000);
    const node = await change('create', seed);
    const url = `/en/node/${node.id}`;
    try {
      expect(node.published).toBe(true);
      expect((await goto(page, url, info)).status()).toBe(200);
      await expect(page.locator('body')).toContainText(node.title);
      const draft = await change('unpublish', seed, node);
      expect(draft.published).toBe(false);
      expect(draft.revision).not.toBe(node.revision);
      for (const role of ['admin', 'basic']) {
        const context = await browser.newContext({ baseURL, storageState: authPath(variant(info), role) });
        try {
          await networkGuard(context);
          const reader = await context.newPage();
          const allowed = role === 'admin' || draft.ownerCanViewDrafts;
          expect((await goto(reader, url, info)).status(), role).toBe(allowed ? 200 : 403);
          if (allowed) await expect(reader.locator('body')).toContainText(draft.title);
          else await expect(reader.locator('body')).not.toContainText(draft.title);
        }
        finally {
          await context.close();
        }
      }
      for (const path of [url, `/es/node/${node.id}`, `${url}/revisions`, `${url}/revisions/${node.revision}/view`]) {
        expect((await goto(page, path, info)).status(), path).toBe(403);
        await expect(page.locator('body')).not.toContainText(draft.title);
      }
    }
    finally {
      await change('cleanup', seed, node);
    }
  });
}
