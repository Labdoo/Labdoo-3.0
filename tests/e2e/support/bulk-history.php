<?php

/**
 * @file
 * Reads just the revision and action evidence for controlled bulk clones.
 */

declare(strict_types=1);

require __DIR__ . '/assert-isolated.php';

$ids = explode(',', getenv('LABDOO_BULK_IDS'));
$storage = \Drupal::entityTypeManager()->getStorage('node');
$history = [];
foreach ($ids as $id) {
  if (!preg_match('/^\d{9}$/D', $id)) {
    throw new RuntimeException('Invalid fixture ID.');
  }
  $devices = $storage->loadByProperties(['type' => 'dootronic', 'title' => $id]);
  $device = reset($devices);
  if (!$device || $device->get('field_model')->value !== 'E2E Laptop Main') {
    throw new RuntimeException('Expected an isolated bulk clone.');
  }
  $revisions = $storage->getQuery()->accessCheck(FALSE)->allRevisions()
    ->condition('nid', $device->id())->sort('vid')->execute();
  $actors = [];
  foreach (array_keys($revisions) as $vid) {
    $actors[] = (int) $storage->loadRevision($vid)->getRevisionUserId();
  }
  $events = $storage->getQuery()->accessCheck(FALSE)->condition('type', 'action')
    ->condition('body.value', '/node/' . $device->id() . '"', 'CONTAINS')
    ->sort('nid')->execute();
  $titles = [];
  foreach ($storage->loadMultiple($events) as $event) {
    $titles[] = explode(' in ', $event->label())[0];
  }
  $history[] = ['authors' => $actors, 'events' => $titles];
}
echo 'HISTORY:' . json_encode($history, JSON_THROW_ON_ERROR);
