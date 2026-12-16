<?php

declare(strict_types=1);

namespace Drupal\labdoo_dootrip\Service;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Locale\CountryManager;
use Drupal\node\NodeInterface;

/**
 * Groups trip IDs by endpoint without geocoding during dashboard requests.
 */
final class TripCountryIndex {

  private const FIELDS = [
    'origin_country' => 'field_origin_of_the_trip',
    'destination_country' => 'field_destination_of_the_trip',
  ];

  private const TAGS = ['node_list:dootrip', 'config:views.view.dootrips_dashboard'];

  public function __construct(
    private readonly Connection $database,
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly CacheBackendInterface $cache,
    private readonly CacheTagsInvalidatorInterface $invalidator,
  ) {}

  /**
   * Retains provider codes separately from the original migrated addresses.
   */
  public function remember(NodeInterface $trip, array $codes): void {
    $store = $this->keyValue->get('labdoo_dootrip_countries');
    $id = (string) $trip->id();
    $previous = $store->get($id, []);
    $current = [];
    foreach (self::FIELDS as $key => $field) {
      $point = $trip->get($field)->value;
      if (!$point) {
        continue;
      }
      if (!empty($codes[$key])) {
        $current[$key] = ['point' => $point, 'code' => strtoupper($codes[$key])];
      }
      elseif (($previous[$key]['point'] ?? NULL) === $point) {
        $current[$key] = $previous[$key];
      }
    }
    if ($previous !== $current) {
      $store->set($id, $current);
      $this->invalidator->invalidateTags(self::TAGS);
    }
  }

  /**
   * Returns candidate IDs only. Views still enforces access and publication.
   */
  public function matches(string $key, string $country): array {
    $cid = 'labdoo_dootrip:country_index';
    $cached = $this->cache->get($cid);
    if ($cached) {
      return $cached->data[$key][$country] ?? [];
    }

    // V2 labels were built in English, ending with the country name.
    $names = [];
    foreach (CountryManager::getStandardList() as $code => $name) {
      $names[$name->getUntranslatedString()] = $code;
    }
    $legacy = $this->keyValue->get('labdoo_dootrip_location_labels')->getAll();
    $resolved = $this->keyValue->get('labdoo_dootrip_countries')->getAll();
    $index = [];
    foreach (self::FIELDS as $direction => $field) {
      $points = $this->database->select('node__' . $field, 'p')
        ->fields('p', ['entity_id', $field . '_value'])
        ->condition('deleted', 0)
        ->condition('delta', 0)
        ->execute();
      foreach ($points as $row) {
        $id = (int) $row->entity_id;
        $point = $row->{$field . '_value'};
        $stored = $resolved[$id][$direction] ?? [];
        $label = $legacy[$id . ':' . $field] ?? [];
        // A location edit invalidates both sources until the point matches.
        if ($point && ($stored['point'] ?? NULL) === $point) {
          $code = $stored['code'];
        }
        elseif ($point && ($label['value'] ?? NULL) === $point) {
          $parts = explode(', ', $label['label']);
          $code = $names[end($parts)] ?? NULL;
        }
        else {
          continue;
        }
        if ($code) {
          $index[$direction][$code][] = $id;
        }
      }
    }
    $this->cache->set($cid, $index, CacheBackendInterface::CACHE_PERMANENT, self::TAGS);
    return $index[$key][$country] ?? [];
  }

}
