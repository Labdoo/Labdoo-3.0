<?php

declare(strict_types=1);

namespace Drupal\labdoo_quotes;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;

/**
 * Stores editorial quotes separately from bundled files and configuration.
 */
final class QuoteStore {

  public const CACHE_TAG = 'labdoo_quotes:custom';

  /**
   * Site-specific entries keyed individually to avoid replacing the catalog.
   */
  private readonly KeyValueStoreInterface $entries;

  /**
   * Constructs the quote store.
   */
  public function __construct(
    KeyValueFactoryInterface $factory,
    private readonly CacheTagsInvalidatorInterface $invalidator,
  ) {
    $this->entries = $factory->get('labdoo_quotes.custom');
  }

  /**
   * Returns all editorial quotes, including unpublished ones.
   */
  public function all(): array {
    return $this->entries->getAll();
  }

  /**
   * Stores one complete multilingual entry.
   */
  public function save(string $id, array $entry): void {
    $this->entries->set($id, $entry);
    $this->invalidator->invalidateTags([self::CACHE_TAG]);
  }

  /**
   * Removes one editorial entry.
   */
  public function delete(string $id, bool $bundled): void {
    if ($bundled) {
      $this->entries->set($id, ['deleted' => TRUE]);
    }
    else {
      $this->entries->delete($id);
    }
    $this->invalidator->invalidateTags([self::CACHE_TAG]);
  }

}
