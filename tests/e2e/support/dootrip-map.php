<?php

/**
 * @file
 * Provides an editable trip owned by the unprivileged test account.
 */

declare(strict_types=1);

use Drupal\Core\Site\Settings;
use Drupal\node\Entity\Node;

require __DIR__ . '/harden.php';

$state = Settings::get('labdoo_e2e_state');
$fixtures = json_decode(file_get_contents($state . '/integration-fixtures.json'), TRUE, 512, JSON_THROW_ON_ERROR);
$owner = $fixtures['accounts']['basic']['id'];
$label = 'E2E dootrip map';
$file = $state . '/dootrip-map.json';
$operation = getenv('LABDOO_TRIP_MAP_OP');
if ($operation === 'create' && !is_file($file)) {
  $trip = Node::load($fixtures['nodes']['Trip']['id'])->createDuplicate();
  $trip->setOwnerId($owner)->set('field_dootripper_s', [$owner]);
  $trip->set('field_laptops', [])->set('field_dootrip_notes', $label);
  $trip->skip_geocoding_enqueue = TRUE;
  $trip->skip_recompute_enqueue = TRUE;
  $trip->skip_action_generation = TRUE;
  $trip->save();
  file_put_contents($file, json_encode((int) $trip->id(), JSON_THROW_ON_ERROR));
  echo 'TRIP_MAP_ID:' . $trip->id();
}
elseif ($operation === 'cleanup' && is_file($file)) {
  $trip = Node::load(json_decode(file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR));
  if (!$trip || $trip->bundle() !== 'dootrip' || (int) $trip->getOwnerId() !== $owner || $trip->get('field_dootrip_notes')->value !== $label) {
    throw new RuntimeException('Unexpected trip map fixture.');
  }
  $trip->delete();
  unlink($file);
}
else {
  throw new RuntimeException('Invalid trip map fixture state or operation.');
}
