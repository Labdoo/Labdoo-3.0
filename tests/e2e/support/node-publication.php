<?php

/**
 * @file
 * Exercises publication transitions on dedicated isolated copies.
 */

declare(strict_types=1);

use Drupal\Core\Site\Settings;
use Drupal\labdoo_common\Utility\EntityMetadata;
use Drupal\user\Entity\User;

require __DIR__ . '/harden.php';

$state = Settings::get('labdoo_e2e_state');
$seed = json_decode(file_get_contents($state . '/integration-fixtures.json'), TRUE, 512, JSON_THROW_ON_ERROR);
$storage = \Drupal::entityTypeManager()->getStorage('node');
$op = getenv('LABDOO_PUBLICATION_OP');
$owner = User::load($seed['accounts']['basic']['id']);
$switcher = \Drupal::service('account_switcher');
$switcher->switchTo(User::load($seed['accounts']['admin']['id']));
$previous = \Drupal::state()->get('labdoo_migrate_is_running', FALSE);
\Drupal::state()->set('labdoo_migrate_is_running', TRUE);
try {
  if ($op === 'create') {
    $key = getenv('LABDOO_PUBLICATION_SEED');
    if (!in_array($key, ['Trip', 'School', 'Laptop Main', 'Hub Alpha'], TRUE)) {
      throw new RuntimeException('Unexpected publication fixture.');
    }
    $node = $storage->load($seed['nodes'][$key]['id'])->createDuplicate();
    $node->setOwner($owner)->setPublished();
  }
  else {
    $node = $storage->load((int) getenv('LABDOO_PUBLICATION_ID'));
    if (!$node || $node->uuid() !== getenv('LABDOO_PUBLICATION_UUID')
      || $node->getRevisionLogMessage() !== 'E2E publication access') {
      throw new RuntimeException('Refusing to modify an unrelated node.');
    }
  }
  foreach (['skip_geocoding_enqueue', 'skip_recompute_enqueue', 'skip_action_generation'] as $flag) {
    EntityMetadata::set($node, $flag, TRUE);
  }
  if ($op === 'cleanup') {
    $node->delete();
    return;
  }
  if ($op === 'unpublish') {
    $node->setUnpublished();
  }
  elseif ($op !== 'create') {
    throw new RuntimeException('Unknown publication operation.');
  }
  $node->setNewRevision(TRUE);
  $node->setRevisionLogMessage('E2E publication access');
  $node->save();
  $node = $storage->loadUnchanged($node->id());
  echo 'PUBLICATION_JSON:' . json_encode([
    'id' => (int) $node->id(),
    'uuid' => $node->uuid(),
    'revision' => (int) $node->getRevisionId(),
    'published' => $node->isPublished(),
    'ownerCanViewDrafts' => $owner->hasPermission('view own unpublished content'),
    'title' => $node->getTitle(),
  ], JSON_THROW_ON_ERROR) . PHP_EOL;
}
finally {
  \Drupal::state()->set('labdoo_migrate_is_running', $previous);
  $switcher->switchBack();
}
