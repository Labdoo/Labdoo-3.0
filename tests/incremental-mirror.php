<?php

/**
 * @file
 * Verifies exact Action identity with disposable D7 tables and a V3 rollback.
 */

declare(strict_types=1);

use Drupal\Core\Database\Database;
use Drupal\Core\Lock\NullLockBackend;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\labdoo_migrate\Services\Incremental\DeltaEngine;
use Drupal\labdoo_migrate\Services\Incremental\DeltaStore;
use Drupal\labdoo_migrate\Services\Incremental\MirrorAudit;
use Drupal\labdoo_migrate\Services\Incremental\NodeSourceReader;
use Drupal\labdoo_migrate\Services\Incremental\NodeSyncAdapter;
use Drupal\labdoo_migrate\Services\Incremental\ReadOnlyEntityLoader;

require __DIR__ . '/e2e/support/assert-isolated.php';
$db = \Drupal::database();
$options = $db->getConnectionOptions();
$options['prefix'] = 'mf_' . bin2hex(random_bytes(5)) . '_';
Database::addConnectionInfo('mirror_fixture', 'default', $options);
$fixture = Database::getConnection('default', 'mirror_fixture');
$int = ['type' => 'int', 'not null' => TRUE, 'default' => 0];
$str = ['type' => 'varchar', 'length' => 255, 'not null' => TRUE, 'default' => ''];
$nodeColumns = array_fill_keys(['nid', 'vid', 'tnid', 'changed', 'status', 'uid', 'created'], $int);
$nodeColumns += array_fill_keys(['type', 'language', 'title'], $str);
$locationColumns = ['country', 'city', 'postal_code', 'street', 'latitude', 'longitude', 'coords'];
$schemas = [
  'node' => ['fields' => $nodeColumns, 'primary key' => ['nid']],
  'users' => ['fields' => ['uid' => $int], 'primary key' => ['uid']],
  'field_config_instance' => ['fields' => array_fill_keys(['field_name', 'entity_type', 'bundle'], $str) + ['deleted' => $int]],
  'location' => ['fields' => ['lid' => $int] + array_fill_keys($locationColumns, $str)],
  'location_instance' => ['fields' => array_fill_keys(['nid', 'vid', 'lid'], $int)],
];
$base = array_fill_keys(['entity_id', 'revision_id', 'deleted', 'delta'], $int)
  + array_fill_keys(['entity_type', 'bundle', 'language', 'body_format'], $str);
$mappingPath = dirname(__DIR__) . '/web/modules/custom/labdoo_migrate/config/fields_mapping/';
foreach (['action', 'laptop'] as $type) {
  $config = json_decode(file_get_contents($mappingPath . $type . '.json'), TRUE, 512, JSON_THROW_ON_ERROR);
  foreach ($config['fields_mapping'] as $mapping) {
    foreach ($mapping['source']['fields'] as $field) {
      $table = $field['table'];
      if (str_starts_with($table, 'field_data_')) {
        $column = $field['field'];
        $schemas[$table]['fields'] = $base + [$column => str_ends_with($column, '_target_id') ? $int : $str];
      }
    }
  }
}
$passed = [];
$assert = static function (bool $ok, string $test) use (&$passed): void {
  if (!$ok) {
    throw new LogicException($test);
  }
  $passed[] = $test;
};
$rejects = static function (callable $call, string $reason, string $test) use ($assert): void {
  try {
    $call();
  }
  catch (RuntimeException | InvalidArgumentException $exception) {
    $assert(str_contains($exception->getMessage(), $reason), $test . ' (guard)');
    return;
  }
  throw new LogicException($test);
};
$tables = [];
try {
  foreach ($schemas as $name => $schema) {
    $fixture->schema()->createTable($name, $schema);
    $tables[] = $name;
  }
  $tx = $db->startTransaction();
  $addressConfig = 'field.field.node.action.field_address';
  \Drupal::configFactory()->getEditable($addressConfig)->set('settings.field_overrides.locality.override', 'optional')->save();
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();

  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $nid = (int) $db->query('SELECT MIN(n.nid+1) FROM {node} n LEFT JOIN {node} t ON t.nid=n.nid+1 WHERE t.nid IS NULL AND n.nid>1000')->fetchField();
  $extra = (int) $db->query("SELECT MAX(nid) FROM {node} WHERE type='action'")->fetchField();
  if (!$nid || !$extra || $storage->load($nid)) {
    throw new RuntimeException('Expected an unused ID and regenerated Actions in this clone.');
  }
  $root = [
    'nid' => $nid,
    'vid' => $nid,
    'type' => 'action',
    'title' => 'Mirror fixture',
    'created' => 1234567890,
    'changed' => 1234567890,
    'language' => 'en',
    'status' => 1,
  ];
  $fixture->insert('node')->fields($root)->execute();
  $row = [
    'entity_id' => $nid,
    'revision_id' => $nid,
    'entity_type' => 'node',
    'bundle' => 'action',
    'language' => 'und',
  ];
  $fixture->insert('field_data_field_action_type')->fields($row + ['field_action_type_value' => 'Hub'])->execute();
  $location = ['lid' => 1, 'latitude' => '40.41', 'longitude' => '-3.70', 'city' => 'Madrid', 'country' => 'es'];
  $fixture->insert('location')->fields($location)->execute();
  $fixture->insert('location_instance')->fields(['lid' => 1, 'nid' => $nid, 'vid' => $nid])->execute();
  $reader = new NodeSourceReader($fixture);
  $normal = new NodeSyncAdapter($fixture, $db, $reader);
  $mirror = new NodeSyncAdapter($fixture, $db, $reader, TRUE);
  $store = new DeltaStore($db);
  $lock = new NullLockBackend();
  $key = $reader->identity();
  $engine = new DeltaEngine($reader, $mirror, $store, $lock, $key);
  $assert($normal->destinations('action', [$nid])[$nid]['conflict'] === 'unreconciled_regenerated_actions', 'Normal incremental mode still blocks regenerated Actions');
  $assert(!$mirror->destinations('action', [$nid])[$nid]['conflict'], 'Mirror accepts an unoccupied source Action NID');
  $plan = $engine->plan('action');
  $assert(isset($plan['operations']['create']['pending']), 'Plans the missing Action at its source ID');
  $default = new DeltaEngine($reader, $normal, $store, $lock, $key);
  $rejects(fn() => $default->apply($plan['run_id']), 'mapping or bundle changed', 'Mirror manifests cannot cross policies');
  $engine->apply($plan['run_id']);
  $storage->resetCache([$nid]);
  $assert(ReadOnlyEntityLoader::node($nid)?->label() === 'Mirror fixture', 'Imported Action retains its exact V2 NID');
  $assert($storage->load($extra) !== NULL, 'Import never deletes regenerated Actions');
  $assert(isset($engine->plan('action', ['dry_run' => TRUE])['operations']['baseline']), 'Repeat compares the stored projection without a duplicate');
  $audit = new MirrorAudit($fixture, $db, $lock);
  $rejects(fn() => $audit->review('book'), 'supported node mapping', 'Wiki cannot be pruned');
  $rejects(fn() => $audit->review('all', 0, 'all'), 'supported node mapping', 'Global deletion refused');
  $fixture->insert('node')->fields(['type' => 'book', 'nid' => $extra] + $root)->execute();
  $inventory = $audit->review('all');
  $ids = $inventory['action_nids'];
  $assert($ids['same_nid'] === 1 && !$ids['only_v2'] && $ids['only_v3'] > 1, 'Action inventory compares NID sets');
  $assert((int) $inventory['v2']['excluded_wiki']['book'] === 1, 'Coverage separates wiki content');
  $assert($audit->review('action', 1)['blocked_nids'] === [$extra], 'Wiki NID collisions cannot be pruned');
  $fixture->update('node')->fields(['type' => 'action'])->condition('nid', $extra)->execute();
  $assert(isset($engine->plan('action', ['dry_run' => TRUE])['operations']['conflict']), 'Untracked same-NID collisions are blocked');
  $fixture->update('node')->fields(['language' => 'es', 'tnid' => $nid])->condition('nid', $extra)->execute();
  $assert(isset($engine->plan('action', ['dry_run' => TRUE])['operations']['unsupported']), 'Separate Action NIDs never collapse into a translation');
  $fixture->delete('node')->condition('nid', $extra)->execute();
  $changeLink = static function (int $id) use ($db, $nid): void {
    $db->update('labdoo_migrate_tracking')->fields(['destination_id' => $id])
      ->condition('entity_type', 'node')->condition('bundle', 'action')->condition('source_id', $nid)->execute();
  };
  $changeLink($extra);
  $assert($mirror->destinations('action', [$nid])[$nid]['conflict'] === 'Action NID differs from V2', 'Tracked alternate Action NIDs are blocked');
  $changeLink($nid);
  $baseline = $db->update(DeltaStore::SNAPSHOT)->fields(['destination_id' => $extra]);
  $baseline->condition('source_type', 'action')->condition('source_id', $nid)->execute();
  $assert(isset($engine->plan('action', ['dry_run' => TRUE])['operations']['conflict']), 'Conflicting historical identity blocks overwrite');
  $db->update(DeltaStore::SNAPSHOT)->fields(['destination_id' => $nid])
    ->condition('source_type', 'action')->condition('source_id', $nid)->execute();
  $fixture->update('location')->fields(['postal_code' => '28001'])->condition('lid', 1)->execute();
  $assert(isset($engine->plan('action', ['dry_run' => TRUE])['operations']['unsupported']), 'Hidden address data is reported before write');
  $fixture->update('location')->fields(['postal_code' => '', 'latitude' => '', 'longitude' => ''])->condition('lid', 1)->execute();
  $assert(isset($engine->plan('action', ['dry_run' => TRUE])['operations']['unsupported']), 'Missing coordinates block the Action');
  $fixture->update('location')->fields($location)->condition('lid', 1)->execute();
  $db->update('node_field_data')->fields(['title' => 'Local change'])->condition('nid', $nid)->execute();
  $update = $engine->plan('action');
  $assert(isset($update['operations']['update']['pending']), 'Mirror repairs local edits even after initial adoption');
  $assert(isset($audit->review('action', 1)['blocked']), 'Pruning requires an equal forward projection');
  $engine->apply($update['run_id']);
  $assert(ReadOnlyEntityLoader::node($nid)?->label() === 'Mirror fixture', 'V2 restores mapped fields at the original NID');
  $reference = [
    'bundle' => 'gallery',
    'entity_id' => $nid,
    'revision_id' => $nid,
    'langcode' => 'en',
    'delta' => 0,
    'deleted' => 0,
    'field_parent_target_id' => $extra,
  ];
  $db->insert('node__field_parent')->fields($reference)->execute();
  $assert($audit->review('action', 1)['blocked_nids'] === [$extra], 'Incoming gallery reference blocks deletion');
  $db->delete('node__field_parent')->condition('entity_id', $nid)->execute();
  $review = $audit->review('action', 1);
  $assert($review['selected_nids'] === [$extra] && $review['extra_nodes'] > 1, 'Reverse review includes untracked extra Actions');
  $token = $review['review_token'];
  $maintenance = \Drupal::state()->get('system.maintenance_mode');
  try {
    \Drupal::state()->set('system.maintenance_mode', TRUE);
    $db->update('node_field_data')->fields(['title' => 'Changed after review'])->condition('nid', $extra)->execute();
    $rejects(fn() => $audit->review('action', 1, $token), 'Review changed', 'Stale destructive review refused');
    $fresh = $audit->review('action', 1);
    $deleted = $audit->review('action', 1, $fresh['review_token']);
    $assert($deleted['deleted'] === 1 && !ReadOnlyEntityLoader::node($extra), 'Prunes only the reviewed extra');
    $assert(ReadOnlyEntityLoader::node($nid)?->bundle() === 'action', 'Canonical Action survives pruning');
    $assert($audit->review('action', 1)['extra_nodes'] === $review['extra_nodes'] - 1, 'Reverse count decreases by exactly one');
  }
  finally {
    if ($maintenance === NULL) {
      \Drupal::state()->delete('system.maintenance_mode');
    }
    else {
      \Drupal::state()->set('system.maintenance_mode', $maintenance);
    }
  }
  $locationConfig = 'field.field.node.action.field_locations';
  \Drupal::configFactory()->getEditable($locationConfig)->set('required', FALSE)->save();
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  $historical = new NodeSyncAdapter($fixture, $db, $reader, TRUE);
  $historyEngine = new DeltaEngine($reader, $historical, $store, $lock, $key);
  $oldHub = $extra + 2000000;
  $fixture->insert('field_data_field_hub_action')->fields($row + ['field_hub_action_target_id' => $oldHub])->execute();
  $fixture->update('location')->fields(['latitude' => '180', 'longitude' => '360'])->condition('lid', 1)->execute();
  $fixture->insert('node')->fields(['nid' => $oldHub, 'type' => 'hub'] + $root)->execute();
  $assert(isset($historyEngine->plan('action', ['dry_run' => TRUE])['operations']['unsupported']), 'Existing unmigrated Action references stay blocked');
  $fixture->update('node')->fields(['type' => 'laptop'])->condition('nid', $oldHub)->execute();
  $wrong = $historyEngine->plan('action');
  $items = $store->listItems($wrong['run_id']);
  $invalid = $items[0]['details']['legacy']['en']['invalid_reference_types']['field_hub_action'][0] ?? [];
  $assert($invalid === ['source_id' => $oldHub, 'type' => 'laptop'], 'Wrong source bundle is recorded without a false Action link');
  $fixture->delete('node')->condition('nid', $oldHub)->execute();
  $history = $historyEngine->plan('action');
  $items = $store->listItems($history['run_id']);
  $assert(($items[0]['details']['legacy']['en']['missing_references']['field_hub_action'] ?? []) === [$oldHub], 'Manifest retains the deleted reference ID');
  $fixture->insert('node')->fields(['nid' => $oldHub, 'type' => 'hub'] + $root)->execute();
  $expected = $items[0] + ['mapping_hash' => $historical->context('action')['mapping_hash']];
  $expected['legacy'] = $items[0]['details']['legacy'];
  $rejects(fn() => $historical->apply('action', $nid, $nid, 'update', $expected), 'evidence changed', 'Reappearing source reference invalidates historical review');
  $fixture->delete('node')->condition('nid', $oldHub)->execute();
  $historyEngine->apply($history['run_id']);
  $saved = ReadOnlyEntityLoader::node($nid);
  $assert($saved && $saved->get('field_locations')->isEmpty() && $saved->get('field_hub_action')->isEmpty(), 'Historical Action saves with no false location or link');
  $assert(isset($historyEngine->plan('action', ['dry_run' => TRUE])['operations']['baseline']), 'Historical Action converges at the original NID');
  $oldUid = $extra + 3000000;
  $fixture->update('node')->fields(['uid' => $oldUid])->condition('nid', $nid)->execute();
  $accountPlan = $historyEngine->plan('action');
  $items = $store->listItems($accountPlan['run_id']);
  $assert(($items[0]['details']['legacy']['en']['missing_references']['uid'] ?? []) === [$oldUid], 'Deleted author ID is retained with anonymous attribution');
  $fixture->update('node')->fields(['uid' => 0])->condition('nid', $nid)->execute();
  $fixture->update('location')->fields(['latitude' => '181', 'longitude' => '360'])->condition('lid', 1)->execute();
  $assert(isset($historyEngine->plan('action', ['dry_run' => TRUE])['operations']['unsupported']), 'Unknown invalid coordinates stay blocked');
  $fixture->update('location')->fields($location)->condition('lid', 1)->execute();
  $fixture->update('location')->fields(['country' => 'ZZ'])->condition('lid', 1)->execute();
  $fixture->update('node')->fields(['title' => 'Historical address fixture'])->condition('nid', $nid)->execute();
  $plan = $historyEngine->plan('action');
  $items = $store->listItems($plan['run_id']);
  $assert(($items[0]['details']['legacy']['en']['action_address']['country_code'] ?? NULL) === 'ZZ', 'Invalid Action address is retained in the manifest');
  $historyEngine->apply($plan['run_id']);
  $saved = ReadOnlyEntityLoader::node($nid);
  $assert($saved?->label() === 'Historical address fixture' && $saved->get('field_address')->isEmpty(), 'Unknown country never becomes a structured address');
  $fixture->update('location')->fields(['country' => 'uk', 'city' => ''])->condition('lid', 1)->execute();
  $plan = $historyEngine->plan('action');
  $historyEngine->apply($plan['run_id']);
  $saved = ReadOnlyEntityLoader::node($nid);
  $assert($saved && $saved->get('field_address')->country_code === 'GB' && !$saved->get('field_address')->locality, 'Historic UK code maps to GB with no invented city');
  $fixture->update('location')->fields($location)->condition('lid', 1)->execute();
  $fixture->update('node')->fields(['type' => 'laptop'])->condition('nid', $nid)->execute();
  $fixture->insert('field_data_field_status')->fields(['bundle' => 'laptop', 'field_status_value' => 'S3'] + $row)->execute();
  $assert(isset($audit->review('action', 1)['blocked']), 'Empty source never authorizes cleanup');
  $reader->refresh();
  $mirror->resetRuntime();
  $validation = $mirror->validateNew('laptop', $nid, TRUE);
  $assert(in_array('S3 requires a verified school in V2', $validation['unsupported'], TRUE), 'Staging never bypasses missing S3 schools');
  $school = (int) $db->query("SELECT MIN(nid) FROM {node} WHERE type='edoovillage'")->fetchField();
  $sourceSchool = $extra + 1000000;
  $fixture->insert('node')->fields(['type' => 'edoovillage', 'nid' => $sourceSchool] + $root)->execute();
  $destination = ['bundle' => 'laptop', 'field_edoovillage_destination_target_id' => $sourceSchool];
  $fixture->insert('field_data_field_edoovillage_destination')->fields($destination + $row)->execute();
  $db->insert('labdoo_migrate_tracking')->fields([
    'entity_type' => 'node',
    'bundle' => 'edoovillage',
    'source_id' => $sourceSchool,
    'destination_id' => $nid,
    'last_migrated' => 1,
  ])->execute();
  $reader->refresh();
  $mirror->resetRuntime();
  $validation = $mirror->validateNew('laptop', $nid);
  $assert(in_array('Invalid school identity', $validation['unsupported'], TRUE), 'Wrong destination bundle cannot satisfy S3');
  $db->update('labdoo_migrate_tracking')->fields(['destination_id' => $school])
    ->condition('entity_type', 'node')->condition('bundle', 'edoovillage')->condition('source_id', $sourceSchool)->execute();
  $reader->refresh();
  $mirror->resetRuntime();
  $validation = $mirror->validateNew('laptop', $nid);
  $assert(!$validation['unsupported'] && !$validation['dependencies'], 'Verified school satisfies S3 without staging');
  $db->delete('labdoo_migrate_tracking')->condition('entity_type', 'node')->condition('bundle', 'action')->condition('source_id', $nid)->execute();
  $db->delete(DeltaStore::SNAPSHOT)->condition('source_type', 'action')->condition('source_id', $nid)->execute();
  $stagedId = (int) $db->query('SELECT MIN(n.nid+1) FROM {node} n LEFT JOIN {node} t ON t.nid=n.nid+1 WHERE t.nid IS NULL AND n.nid>:nid', [':nid' => $nid])->fetchField();
  $fixture->insert('node')->fields(['nid' => $stagedId, 'vid' => $stagedId] + $root)->execute();
  $fixture->insert('field_data_field_action_type')->fields([
    'entity_id' => $stagedId,
    'revision_id' => $stagedId,
    'field_action_type_value' => 'Hub',
  ] + $row)->execute();
  $fixture->insert('location_instance')->fields(['lid' => 1, 'nid' => $stagedId, 'vid' => $stagedId])->execute();
  $fixture->update('location')->fields(['country' => 'XX'])->condition('lid', 1)->execute();
  $stagedAdapter = new NodeSyncAdapter($fixture, $db, $reader, TRUE);
  $stageEngine = new DeltaEngine($reader, $stagedAdapter, $store, $lock, $key);
  $stagedRun = $stageEngine->plan('action')['run_id'];
  $previous = $stagedAdapter->context('action')['action_address_predecessor'];
  $store->updateRun($stagedRun, ['mapping_hash' => $previous]);
  $db->update(DeltaStore::ITEM)->fields(['details' => '{}'])
    ->condition('run_id', $stagedRun)->condition('source_id', $stagedId)->execute();

  $rejects(fn() => $stageEngine->apply($stagedRun, ['stage_actions' => TRUE]), 'mapping or bundle changed', 'An inactive run cannot adopt the predecessor mapping');
  \Drupal::state()->set(DeltaEngine::ACTION_STAGE_RUN, $stagedRun);
  $stagedResult = $stageEngine->apply($stagedRun, ['stage_actions' => TRUE]);
  $assert($store->run($stagedRun)['mapping_hash'] === $stagedAdapter->context('action')['mapping_hash'], 'Active staging resumes with the exact recognized predecessor');
  $assert($stagedResult['phase'] === 'prepared' && $stagedResult['operations']['create']['prepared'] === 1, 'Parallel preparation has a separate manifest outcome');
  $staged = ReadOnlyEntityLoader::node($stagedId);
  $anonymous = new AnonymousUserSession();
  $assert($staged && !$staged->isPublished() && !$staged->access('view', $anonymous), 'Prepared Action is invisible to anonymous users');
  $stageItem = $store->findItem($stagedRun, $stagedId);
  $stagedDetails = json_decode($stageItem['details'], TRUE);
  $proof = $stagedDetails['prepared_action'] ?? [];
  $assert(($stagedDetails['legacy']['en']['action_address']['country_code'] ?? NULL) === 'XX', 'An upgraded staging receipt retains a source address it could not previously store');

  $assert(($proof['published_in_v2'] ?? NULL) === TRUE && $proof['uuid'] === $staged?->uuid(), 'Original publication and destination identity survive preparation');
  $rejects(fn() => $stageEngine->apply($stagedRun), 'staging run holds', 'A normal apply cannot publish the preparing inventory');
  $assert($stageEngine->apply($stagedRun, ['stage_actions' => TRUE])['processed_this_call'] === 0, 'Parallel preparation resumes without duplicate writes');
  \Drupal::state()->delete(DeltaEngine::ACTION_STAGE_RUN);
  // A post-request indexer must not attempt to index the rolled back Action.
  if (\Drupal::hasService('search_api.post_request_indexing')) {
    \Drupal::service('search_api.post_request_indexing')->removeFromIndexing('default_index', [
      "entity:node/$nid:en",
      "entity:node/$stagedId:en",
    ]);
  }
  $tx->rollBack();
  unset($tx);
  \Drupal::configFactory()->reset($locationConfig);
  \Drupal::configFactory()->reset($addressConfig);
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  $assert(!ReadOnlyEntityLoader::node($nid) && ReadOnlyEntityLoader::node($extra), 'Rollback restores the clone');
  echo json_encode(['passed' => count($passed), 'cases' => $passed], JSON_THROW_ON_ERROR) . PHP_EOL;
}
finally {
  if (isset($tx)) {
    $tx->rollBack();
  }
  foreach (array_reverse($tables) as $table) {
    $fixture->schema()->dropTable($table);
  }
}
