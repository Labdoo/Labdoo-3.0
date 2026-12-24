<?php

/**
 * @file
 * Verifies validation and rendering of Ghanaian school addresses.
 */

declare(strict_types=1);

use Drupal\node\Entity\Node;

require __DIR__ . '/assert-isolated.php';

$check = static function (string $postalCode): array {
  $node = Node::create([
    'type' => 'edoovillage',
    'title' => 'Address format test',
    'field_address' => [
      'country_code' => 'GH',
      'locality' => 'Accra',
      'postal_code' => $postalCode,
    ],
  ]);
  $field = $node->get('field_address');
  $build = $field->view(['type' => 'address_default', 'label' => 'hidden']);
  $result = [
    'violations' => $field->validate()->count(),
    'rendered' => (string) \Drupal::service('renderer')->renderInIsolation($build),
  ];
  return $result;
};

echo json_encode([
  'ordinary' => $check('GA-543'),
  'digital' => $check('GA-0543-0125'),
  'empty' => $check(''),
  'invalid' => $check('12345'),
], JSON_THROW_ON_ERROR) . PHP_EOL;
