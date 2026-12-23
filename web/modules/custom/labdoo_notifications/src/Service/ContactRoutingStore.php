<?php

declare(strict_types=1);

namespace Drupal\labdoo_notifications\Service;

use Drupal\Core\KeyValueStore\DatabaseStorage;

/**
 * Keeps assignments and the rotation counter in the Webform save transaction.
 */
class ContactRoutingStore extends DatabaseStorage {

  /**
   * Serializes assignment, including concurrent first use of an empty pool.
   */
  public function lockAndRead(string $key): array {
    if (!$this->connection->inTransaction()) {
      throw new \LogicException('Contact assignment requires a submission save transaction.');
    }

    // Upsert a shared row to obtain a write lock even on the first submission.
    // The lock lasts through commit or rollback. Locking reads see the latest
    // counter even when the save transaction already has a read snapshot.
    $this->set('mutex', TRUE);
    $rows = $this->connection->select($this->table, 'kv')
      ->fields('kv', ['name', 'value'])
      ->condition('collection', $this->collection)
      ->condition('name', ['counter', $key], 'IN')
      ->forUpdate()
      ->execute()
      ->fetchAllKeyed();
    return array_map([$this->serializer, 'decode'], $rows);
  }

}
