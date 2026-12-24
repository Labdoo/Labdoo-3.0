import { test, expect, stateDir } from './helpers';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import path from 'node:path';

test('school addresses preserve and validate Ghanaian postcodes and digital addresses', async () => {
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.resolve(__dirname, 'support/ghana-address.php'),
  ], { timeout: 30000 });
  const result = JSON.parse(stdout.split('\n').find(line => line.startsWith('{')) ?? '{}');
  expect(result.ordinary.violations).toBe(0);
  expect(result.ordinary.rendered).toContain('GA-543');
  expect(result.digital.violations).toBe(0);
  expect(result.digital.rendered).toContain('GA-0543-0125');
  expect(result.empty.violations).toBe(0);
  expect(result.invalid.violations).toBeGreaterThan(0);
});
