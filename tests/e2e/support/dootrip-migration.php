<?php

/**
 * @file
 * Verifies preservation of trip identifiers during a guarded import.
 */

declare(strict_types=1);

use Drupal\labdoo_common\Utility\EntityMetadata;
use Drupal\node\Entity\Node;
use Symfony\Component\Yaml\Yaml;

require __DIR__ . '/assert-isolated.php';
$original = 'Dootrip #000006229 - source title';
$state = \Drupal::state();
$prior = $state->get('labdoo_migrate_is_running');
$transaction = \Drupal::database()->startTransaction();
try {
  $config = 'field.field.node.dootrip.field_locations';
  $required = (bool) Yaml::parseFile(dirname(__DIR__, 3) . '/config/sync/' . $config . '.yml')['required'];
  \Drupal::configFactory()->getEditable($config)->set('required', $required)->save();
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  $node = Node::create([
    'type' => 'dootrip',
    'nid' => 270222,
    'title' => $original,
    'field_origin_of_the_trip' => 'POINT (-0.2 5.6)',
    'field_destination_of_the_trip' => 'POINT (2.3 48.8)',
  ]);
  $before = $node->get('field_locations')->validate()->count();
  $state->set('labdoo_migrate_is_running', TRUE);
  $GLOBALS['labdoo_incremental_lock_owner'] = TRUE;
  EntityMetadata::set($node, 'original_entity_id', 270222);
  labdoo_dootrip_entity_presave($node);
  echo json_encode([
    'derived_validation_before_save' => $before,
    'preserved_title' => $node->label() === $original,
    'derived_points' => $node->get('field_locations')->count(),
  ], JSON_THROW_ON_ERROR) . PHP_EOL;
}
finally {
  if ($prior === NULL) {
    $state->delete('labdoo_migrate_is_running');
  }
  else {
    $state->set('labdoo_migrate_is_running', $prior);
  }
  unset($GLOBALS['labdoo_incremental_lock_owner']);
  $transaction->rollBack();
  \Drupal::configFactory()->reset($config);
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
}
