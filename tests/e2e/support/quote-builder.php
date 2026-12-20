<?php

/**
 * @file
 * Temporarily grants the isolated basic fixture the Site builder role.
 */

declare(strict_types=1);

use Drupal\user\Entity\Role;

require __DIR__ . '/assert-isolated.php';

$matches = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['name' => 'e2e_basic']);
$account = reset($matches);
if (!$account || !$account->isActive() || !$account->getEmail() || !str_ends_with($account->getEmail(), '@example.invalid')) {
  throw new RuntimeException('Unexpected site builder fixture.');
}
$store = \Drupal::service('labdoo_quotes.store');
switch (getenv('LABDOO_QUOTE_FIXTURE')) {
  case 'grant':
    if ($account->getRoles(TRUE) || !Role::load('site_builder')) {
      throw new RuntimeException('Expected an unprivileged user and the Site builder role.');
    }
    if ($store->all()) {
      throw new RuntimeException('Expected an empty editorial store in the isolated clone.');
    }
    $account->addRole('site_builder');
    break;

  case 'empty':
    if (!$account->hasRole('site_builder')) {
      throw new RuntimeException('Expected an active quote management test.');
    }
    foreach (\Drupal::service('labdoo_quotes.catalog')->entries() as $id => $entry) {
      if ($id !== 'mandela' && $entry['bundled']) {
        $store->delete($id, TRUE);
      }
    }
    return;

  case 'restore':
    $account->removeRole('site_builder');
    foreach ($store->all() as $id => $entry) {
      if (!empty($entry['deleted']) || $id === 'mandela' || str_starts_with($entry['author'] ?? '', 'E2E ')) {
        $store->delete($id, FALSE);
      }
    }
    break;

  default:
    throw new RuntimeException('Unknown fixture operation.');
}
$account->save();
