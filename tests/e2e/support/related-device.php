<?php

/**
 * @file
 * Isolated device for a school status change and cached neighbor deletion.
 */

declare(strict_types=1);

use Drupal\Core\Site\Settings;
use Drupal\node\Entity\Node;
use Drupal\user\Entity\User;
use Drupal\views\Views;
use Symfony\Component\HttpFoundation\Request;

require __DIR__ . '/harden.php';

$state = Settings::get('labdoo_e2e_state');
$second = getenv('LABDOO_RELATED_SLOT') === 'second';
$file = $state . ($second ? '/related-device-second.json' : '/related-device.json');
$operation = getenv('LABDOO_RELATED_OP');
$fixtures = json_decode(file_get_contents($state . '/integration-fixtures.json'), TRUE, 512, JSON_THROW_ON_ERROR);
$repository = \Drupal::service('labdoo_dootronics.repository');
if ($operation === 'create' && !file_exists($file)) {
  // Auto Entity Label saves again after Drush has popped its request.
  // Linkchecker still needs a request for query access during that save.
  drupal_register_shutdown_function(static function (): void {
    $stack = \Drupal::requestStack();
    if (!$stack->getCurrentRequest()) {
      $stack->push(Request::create('/'));
    }
  });
  $node = Node::load($fixtures['nodes']['Laptop Second']['id'])->createDuplicate();
  $node->skip_geocoding_enqueue = TRUE;
  $node->skip_recompute_enqueue = TRUE;
  $node->skip_action_generation = TRUE;
  $node->set('field_dootronic_status', $second ? 'S1' : 'S2');
  $node->setOwnerId($fixtures['accounts']['basic']['id']);
  $node->set('field_manager', []);
  $node->set('field_locations', []);
  $node->save();
  file_put_contents($file, json_encode([$node->id(), $node->uuid()], JSON_THROW_ON_ERROR));
  $school = $fixtures['nodes']['School']['id'];
  $view = Views::getView('dootronics_dashboard');
  $view->setDisplay('page_2');
  $access = [];
  foreach (['basic', 'admin'] as $role) {
    $actor = User::load($fixtures['accounts'][$role]['id']);
    foreach ([$school, $fixtures['nodes']['Team']['id']] as $id) {
      $view->setArguments([$id]);
      $action = \Drupal::service('plugin.manager.action')->createInstance('labdoo_edoovillage_change_dootronic_status');
      $action->setView($view);
      $access[] = $action->access($node, $actor, TRUE)->isAllowed();
    }
  }
  $result = [
    'id' => $node->id(),
    'vid' => $node->getRevisionId(),
    'title' => $node->label(),
    'previous' => $repository->getPreviousDootronicByTitle($node->label()),
    'access' => $access,
  ];
}
elseif (in_array($operation, ['read', 'cleanup'], TRUE) && file_exists($file)) {
  [$id, $uuid] = json_decode(file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR);
  $node = Node::load($id);
  if (!$node || $node->uuid() !== $uuid || $node->bundle() !== 'dootronic') {
    throw new RuntimeException('Unexpected related device fixture.');
  }
  $result = [
    'status' => $node->get('field_dootronic_status')->value,
    'vid' => $node->getRevisionId(),
    'author' => (int) $node->getRevisionUserId(),
    'located' => !$node->get('field_locations')->isEmpty(),
  ];
  if ($operation === 'cleanup') {
    $node->delete();
    unlink($file);
  }
}
else {
  throw new RuntimeException('Invalid related device operation or fixture state.');
}
echo 'RELATED:' . json_encode($result, JSON_THROW_ON_ERROR);
