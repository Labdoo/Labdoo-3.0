import { test, expect, stateDir } from './helpers';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import path from 'node:path';

test('a guarded trip import preserves its V2 title and generates the route from the supplied points', async () => {
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.resolve(__dirname, 'support/dootrip-migration.php'),
  ], { timeout: 30000 });
  expect(JSON.parse(stdout.split('\n').find(line => line.startsWith('{')) ?? '{}')).toEqual({
    derived_validation_before_save: 0,
    preserved_title: true,
    derived_points: 2,
  });
});
