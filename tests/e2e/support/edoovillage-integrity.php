<?php

/**
 * @file
 * Checks school numbering and clone navigation in the isolated test site.
 */

require __DIR__ . '/harden.php';

use Drupal\Core\Site\Settings;
use Drupal\node\Entity\Node;

$state = Settings::get('labdoo_e2e_state');
$file = $state . '/edoovillage-integrity-fixture.json';
$op = getenv('LABDOO_PROGRAM_TEST_OP') ?: 'create';
if ($op === 'before') {
  // Check allocation independently of the service. Unpublished schools also
  // reserve numbers, but only published schools appear in the navigation.
  $query = \Drupal::database()->select('node_field_data', 'n');
  $query->innerJoin('node', 'base', 'base.nid = n.nid');
  $rows = $query->fields('n', ['nid', 'title', 'status'])
    ->condition('n.type', 'edoovillage')
    ->condition('n.default_langcode', 1)
    ->orderBy('n.nid')
    ->execute();
  $max = 0;
  $lastPublished = 0;
  $lastNid = NULL;
  foreach ($rows as $row) {
    if (!preg_match('/^Edoovillage #(\d+)/i', $row->title, $match)) {
      continue;
    }
    $number = (int) $match[1];
    $max = max($max, $number);
    if ($row->status && $number >= $lastPublished) {
      $lastPublished = $number;
      $lastNid = (int) $row->nid;
    }
  }
  if (!$lastNid) {
    throw new RuntimeException('A published numbered school is required.');
  }
  echo 'PROGRAM_JSON:' . json_encode([
    'last_nid' => $lastNid,
    'maximum' => $max,
    'minimum' => (int) Settings::get('labdoo_edoovillage_sequence_min_next', 0),
  ]);
  return;
}
if ($op === 'cleanup') {
  $fixture = json_decode(file_get_contents($file), TRUE);
  foreach ($fixture['created'] as $nid) {
    Node::load($nid)?->delete();
  }
  echo 'PROGRAM_JSON:' . json_encode(['cleaned' => TRUE]);
  return;
}
$source = Node::load(746);
$node = $source->createDuplicate();
$node->setTitle('Clone of St. Pauls Primary and Secondary School');
$node->set('field_country', 'DE');
$node->set('field_city', 'Bonn');
$node->set('field_project_summary', str_repeat('é', 240));
$node->skip_geocoding_enqueue = TRUE;
$node->skip_recompute_enqueue = TRUE;
$node->skip_action_generation = TRUE;
$transaction = \Drupal::database()->startTransaction();
$node->save();
if (\Drupal::lock()->lockMayBeAvailable('labdoo.edoovillage.id')) {
  throw new RuntimeException('Sequence lock released before root transaction committed.');
}
unset($transaction);
if (!\Drupal::lock()->lockMayBeAvailable('labdoo.edoovillage.id')) {
  throw new RuntimeException('Sequence lock not released after commit.');
}
$fixture = [
  'created' => [(int) $node->id()],
  'title_length' => mb_strlen($node->getTitle()),
  'number' => preg_match('/^Edoovillage #(\d+) - Germany, Bonn:/', $node->getTitle(), $match) ? (int) $match[1] : NULL,
];
file_put_contents($file, json_encode($fixture));
echo 'PROGRAM_JSON:' . json_encode($fixture);
