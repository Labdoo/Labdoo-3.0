<?php

namespace Drupal\labdoo_edoovillage\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Site\Settings;
use Drupal\labdoo_dootronics\Exception\LockException;

/**
 * Service that manages the EdooVillage sequence.
 */
class SequenceManager implements SequenceManagerInterface {

  /**
   * Lock key.
   */
  private const LOCK_KEY = 'labdoo.edoovillage.id';

  /**
   * Lock timeout in seconds.
   */
  private const LOCK_TIMEOUT = 360;

  /**
   * Max time to wait for an existing lock to be released.
   */
  private const LOCK_WAIT_TIMEOUT = 5;

  /**
   * The lock API.
   *
   * @var \Drupal\Core\Lock\LockBackendInterface
   */
  private LockBackendInterface $lock;

  /**
   * The database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  private Connection $database;

  /**
   * SequenceManager constructor.
   *
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The lock API.
   * @param \Drupal\Core\Database\Connection $database
   *   The database connection.
   * @param \Drupal\Core\Site\Settings $settings
   *   The site settings.
   */
  public function __construct(
    LockBackendInterface $lock,
    Connection $database,
    private readonly Settings $settings,
  ) {
    $this->lock = $lock;
    $this->database = $database;
  }

  /**
   * {@inheritDoc}
   */
  public function get(): int {
    if (!$this->lock->acquire(self::LOCK_KEY, self::LOCK_TIMEOUT)) {
      // Another process may be creating/cloning an edoovillage at the same
      // time.
      // Wait briefly and retry once before failing.
      $this->lock->wait(self::LOCK_KEY, self::LOCK_WAIT_TIMEOUT);

      if (!$this->lock->acquire(self::LOCK_KEY, self::LOCK_TIMEOUT)) {
        throw new LockException(self::LOCK_KEY);
      }
    }

    try {
      $id = $this->findNextTitleId();
    }
    finally {
      // On success the caller holds the lock until the transaction ends.
      if (!isset($id)) {
        $this->commit();
      }
    }
    return $id;
  }

  /**
   * {@inheritDoc}
   */
  public function commit(): void {
    $this->lock->release(self::LOCK_KEY);
  }

  /**
   * Allocates above the highest existing title number, starting at one.
   */
  private function findNextTitleId(): int {
    $query = $this->database->select('node_field_data', 'n')
      ->fields('n', ['title'])
      ->condition('n.type', 'edoovillage')
      ->condition('n.title', 'Edoovillage #%', 'LIKE')
      ->condition('n.default_langcode', 1);
    // Deleted nodes can leave stale field rows that must not reserve IDs.
    $query->innerJoin('node', 'base', 'base.nid = n.nid');

    $result = $query->execute();
    $maxId = 0;
    while (($title = $result->fetchField()) !== FALSE) {
      if (preg_match('/^Edoovillage #(\d+)/i', (string) $title, $matches)) {
        $maxId = max($maxId, (int) $matches[1]);
      }
    }

    // While v2 still creates schools, set this minimum in settings.php so v3
    // starts above the highest number assigned by v2.
    $minimum = (int) $this->settings->get('labdoo_edoovillage_sequence_min_next', 0);
    return max($maxId + 1, $minimum);
  }

}
