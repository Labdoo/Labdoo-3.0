import { test, expect, stateDir } from './helpers';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import path from 'node:path';

test('authoritative V2 sync preserves Action NIDs and prunes only reviewed extras', async ({}, info) => {
  test.setTimeout(120000);
  const { stdout } = await promisify(execFile)('python3', [
    path.join(stateDir, '../tools/drush.py'), 'integration', 'php:script',
    path.resolve(__dirname, '../incremental-mirror.php'),
  ], { timeout: 110000 });
  const start = stdout.search(/\{\s*"passed":/);
  expect(start, 'The isolated mirror must return a completed report').toBeGreaterThanOrEqual(0);
  const report = JSON.parse(stdout.slice(start));
  expect(report.passed).toBe(51);
  expect(report.cases).toHaveLength(51);
  expect(new Set(report.cases).size).toBe(51);
  expect(report.cases).toEqual(expect.arrayContaining([
    'Imported Action retains its exact V2 NID',
    'Tracked alternate Action NIDs are blocked',
    'Untracked same-NID collisions are blocked',
    'Wiki NID collisions cannot be pruned',
    'Incoming gallery reference blocks deletion',
    'Stale destructive review refused (guard)',
    'Prunes only the reviewed extra',
    'Staging never bypasses missing S3 schools',
    'Historical Action saves with no false location or link',
    'Manifest retains the deleted reference ID',
    'Existing unmigrated Action references stay blocked',
    'Prepared Action is invisible to anonymous users',
    'Historic UK code maps to GB with no invented city',
    'Original publication and destination identity survive preparation',
    'Rollback restores the clone',
  ]));
  await info.attach('incremental-mirror-cases', {
    body: JSON.stringify(report, null, 2), contentType: 'application/json',
  });
});
