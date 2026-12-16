<?php

/**
 * @file
 * Isolated trips with distinct load, direction and coordinate histories.
 */

declare(strict_types=1);

use Drupal\Core\Site\Settings;
use Drupal\labdoo_e2e\FixtureGeocoder;

require __DIR__ . '/assert-isolated.php';

$state = Settings::get('labdoo_e2e_state');
$manifest = $state . '/trip-filter-fixture.json';
$operation = getenv('LABDOO_TRIP_OP');
$storage = \Drupal::entityTypeManager()->getStorage('node');
$labels = \Drupal::keyValue('labdoo_dootrip_location_labels');
$data = is_file($manifest) ? json_decode(file_get_contents($manifest), TRUE, 512, JSON_THROW_ON_ERROR) : [];
$fields = ['field_origin_of_the_trip', 'field_destination_of_the_trip'];

if ($operation === 'prepare') {
  if (is_file($manifest)) {
    throw new RuntimeException('An existing fixture must be cleaned up first.');
  }
  $fixtures = json_decode(file_get_contents($state . '/integration-fixtures.json'), TRUE, 512, JSON_THROW_ON_ERROR);
  $prototype = $storage->load($fixtures['nodes']['Trip']['id']);
  foreach (['free', 'full', 'reverse'] as $name) {
    $trip = $prototype->createDuplicate();
    $trip->setPublished();
    $trip->skip_geocoding_enqueue = TRUE;
    $trip->set('field_dootrip_notes', 'E2E endpoint filter test');
    $trip->set('field_full', (int) ($name === 'full'));
    $trip->set('field_laptops', []);
    $points = ['POINT (-3.7 40.4)', 'POINT (13.4 52.5)'];
    $countries = ['Madrid, Spain', 'Berlin, Germany'];
    foreach ($fields as $i => $field) {
      $trip->set($field, $points[$name === 'reverse' ? 1 - $i : $i]);
    }
    $trip->save();
    $id = (int) $trip->id();
    $data[$name] = ['id' => $id, 'title' => $trip->label()];
    file_put_contents($manifest, json_encode($data, JSON_THROW_ON_ERROR));
    foreach ($fields as $i => $field) {
      $labels->set($id . ':' . $field, [
        'label' => $countries[$name === 'reverse' ? 1 - $i : $i],
        'value' => $trip->get($field)->value,
      ]);
    }
  }
}
elseif (in_array($operation, ['move', 'geocode', 'cleanup'], TRUE)) {
  foreach ($data as $name => $record) {
    $trip = $storage->load($record['id']);
    if (!$trip || $trip->bundle() !== 'dootrip' || $trip->get('field_dootrip_notes')->value !== 'E2E endpoint filter test') {
      throw new RuntimeException('Unexpected trip fixture.');
    }
    if ($operation === 'cleanup') {
      foreach ($fields as $field) {
        $labels->delete($record['id'] . ':' . $field);
      }
      $trip->delete();
    }
    elseif ($name === 'free' && $operation === 'move') {
      $trip->skip_geocoding_enqueue = TRUE;
      $trip->set('field_destination_of_the_trip', 'POINT (-4.2 40.6)');
      $trip->save();
    }
    elseif ($name === 'free') {
      if (!(\Drupal::service('geocoder') instanceof FixtureGeocoder)) {
        throw new RuntimeException('Only the fixture geocoder is allowed.');
      }
      $worker = \Drupal::service('plugin.manager.queue_worker')->createInstance('labdoo_dootrip_geocoding');
      $worker->processItem(['nid' => $record['id']]);
      $worker->processItem(['nid' => $record['id']]);
    }
  }
  if ($operation === 'cleanup' && is_file($manifest)) {
    unlink($manifest);
  }
}
else {
  throw new RuntimeException('Invalid fixture operation.');
}
echo 'TRIPS:' . json_encode($data, JSON_THROW_ON_ERROR);
