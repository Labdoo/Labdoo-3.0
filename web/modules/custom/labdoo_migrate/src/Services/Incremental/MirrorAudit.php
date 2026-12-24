<?php

declare(strict_types=1);

namespace Drupal\labdoo_migrate\Services\Incremental;

use Drupal\Core\Database\Connection;
use Drupal\Core\Lock\LockBackendInterface;

/**
 * Reviews the reverse side of a complete, authoritative node projection.
 */
final class MirrorAudit {

  private const WIKI = ['book', 'mini_wiki_page'];
  private const LOCK = 'labdoo_migrate.delta';

  /**
   * Source membership checks independent of the forward projection.
   */
  private readonly NodeSourceReader $reader;

  /**
   * Supplies the authoritative projection for this audit.
   */
  private readonly NodeSyncAdapter $adapter;

  public function __construct(
    private readonly Connection $source,
    private readonly Connection $destination,
    private readonly LockBackendInterface $lock,
  ) {
    $this->reader = new NodeSourceReader($source);
    $this->adapter = new NodeSyncAdapter($source, $destination, $this->reader, TRUE);
  }

  /**
   * Reports coverage separately from equality, including unmapped content.
   */
  private function inventory(): array {
    $result = ['read_only' => TRUE, 'mappings' => NodeSyncAdapter::MIRROR_TYPES];
    foreach (['v2' => $this->source, 'v3' => $this->destination] as $side => $db) {
      $query = $db->select('node', 'n')->fields('n', ['type'])->groupBy('type')->orderBy('type');
      $query->addExpression('COUNT(*)', 'total');
      $counts = $query->execute()->fetchAllKeyed();
      $mapped = $side === 'v2' ? array_keys(NodeSyncAdapter::MIRROR_TYPES) : array_values(NodeSyncAdapter::MIRROR_TYPES);
      $result[$side] = [
        'mapped_nodes' => array_intersect_key($counts, array_flip($mapped)),
        'excluded_wiki' => array_intersect_key($counts, array_flip(self::WIKI)),
        'requires_separate_migration' => array_diff_key($counts, array_flip(array_merge($mapped, self::WIKI))),
        'comments_outside_node_sync' => $db->schema()->tableExists('comment') ? (int) $db->select('comment')->countQuery()->execute()->fetchField() : NULL,
      ];
    }
    $result['action_nids'] = $this->actionIds();
    return $result;
  }

  /**
   * Counts exact Action NID intersections even before the first import.
   */
  private function actionIds(): array {
    $sourceCount = (int) $this->source->select('node')->condition('type', 'action')->countQuery()->execute()->fetchField();
    $cursor = 0;
    $total = 0;
    $common = 0;
    do {
      $ids = $this->destination->select('node', 'n')->fields('n', ['nid'])
        ->condition('type', 'action')->condition('nid', $cursor, '>')
        ->orderBy('nid')->range(0, 500)->execute()->fetchCol();
      $total += count($ids);
      $cursor = (int) end($ids);
      $common += array_count_values($this->reader->existing($ids))['action'] ?? 0;
    } while (count($ids) === 500);
    return [
      'same_nid' => $common,
      'only_v2' => $sourceCount - $common,
      'only_v3' => $total - $common,
    ];
  }

  /**
   * Rebuilds the review before accepting a destructive operation.
   */
  public function review(string $type, int $limit = 0, ?string $prune = NULL): array {
    if ($type === 'all' && $prune === NULL && !$limit) {
      return $this->inventory();
    }
    if ($limit < 0 || !isset(NodeSyncAdapter::MIRROR_TYPES[$type]) || $this->adapter->context($type)['bundle'] !== NodeSyncAdapter::MIRROR_TYPES[$type]) {
      throw new \InvalidArgumentException('Select one explicitly supported node mapping.');
    }
    if ($prune === NULL) {
      return $this->scan($type, $limit, NULL);
    }
    if (!preg_match('/^[a-f0-9]{64}$/D', $prune) || !\Drupal::state()->get('system.maintenance_mode')) {
      throw new \RuntimeException('Pruning requires maintenance mode and a reviewed SHA-256 token.');
    }
    $this->lease();
    $GLOBALS['labdoo_incremental_lock_owner'] = TRUE;
    try {
      return $this->scan($type, $limit, $prune);
    }
    finally {
      $this->lock->release(self::LOCK);
      unset($GLOBALS['labdoo_incremental_lock_owner']);
    }
  }

  /**
   * Renews the same writer lease as the incremental importer.
   */
  private function lease(): void {
    if (\Drupal::state()->get('labdoo_migrate_is_running') || !$this->lock->acquire(self::LOCK, 300)) {
      throw new \RuntimeException('Another migration is active or the writer lease was lost.');
    }
  }

  /**
   * Requires a one-to-one, equal projection before removing any extra nodes.
   */
  private function scan(string $type, int $limit, ?string $prune): array {
    $bundle = NodeSyncAdapter::MIRROR_TYPES[$type];
    $digest = hash_init('sha256');
    hash_update_file($digest, __FILE__);
    $matched = [];
    $observe = function (array $items) use (&$matched, $digest, $prune): void {
      if ($prune !== NULL) {
        $this->lease();
      }
      foreach ($items as $item) {
        hash_update($digest, json_encode($item, JSON_THROW_ON_ERROR));
        if ($item['operation'] === 'baseline') {
          $matched[$item['destination_id']] = TRUE;
        }
      }
    };
    $store = new DeltaStore($this->destination);
    $store->assertInstalled();
    $engine = new DeltaEngine($this->reader, $this->adapter, $store, $this->lock, $this->reader->identity());
    $report = $engine->plan($type, ['dry_run' => TRUE], $observe);
    $context = $this->adapter->context($type);
    hash_update($digest, json_encode([$type, $context, $this->reader->identity(), $limit], JSON_THROW_ON_ERROR));
    $roots = $report['source_roots'];
    $ready = !empty($report['mirror']) && !$report['partial'] && $roots > 0
      && count($matched) === $roots && ($report['operations']['baseline'] ?? 0) === $roots
      && !array_diff(array_keys($report['operations']), ['baseline', 'deleted']);
    $total = (int) $this->destination->select('node')->condition('type', $bundle)->countQuery()->execute()->fetchField();
    $report['destination_nodes'] = $total;
    $report['verified_pairs'] = count($matched);
    $report['aligned'] = FALSE;
    if (!$ready) {
      if ($prune !== NULL) {
        throw new \RuntimeException('Resolve the incomplete source projection before pruning.');
      }
      if ($type === 'action') {
        $report['action_nids'] = $this->actionIds();
      }
      return $report + ['blocked' => 'empty_or_incomplete_projection'];
    }

    $before = PHP_INT_MAX;
    $selected = [];
    $extra = 0;
    $blocked = [];
    do {
      if ($prune !== NULL) {
        $this->lease();
      }
      $ids = $this->destination->select('node', 'n')->fields('n', ['nid'])
        ->condition('type', $bundle)->condition('nid', $before, '<')
        ->orderBy('nid', 'DESC')->range(0, 250)->execute()->fetchCol();
      if (!$ids) {
        break;
      }
      $before = (int) end($ids);
      $unknown = array_keys(array_diff_key(array_flip($ids), $matched));
      foreach ($ids as $id) {
        unset($matched[$id]);
      }
      $extra += count($unknown);
      hash_update($digest, json_encode($unknown, JSON_THROW_ON_ERROR));
      if ($limit) {
        $unknown = array_slice($unknown, 0, $limit - count($selected) - count($blocked));
      }
      if ($unknown) {
        $rows = $this->candidates($type, $unknown);
        $selected += $rows;
        $blocked = array_merge($blocked, array_diff($unknown, array_keys($rows)));
        hash_update($digest, json_encode($rows, JSON_THROW_ON_ERROR));
      }
    } while (count($ids) === 250);

    $this->checkSource($type, $report);
    if ($matched || $total !== $roots + $extra) {
      throw new \RuntimeException('Destination membership changed during review.');
    }
    $report['extra_nodes'] = $extra;
    $report['selected_nids'] = array_keys($selected);
    $report['blocked_nids'] = $blocked;
    $report['aligned'] = !$extra;
    $token = $selected && !$blocked ? hash_final($digest) : NULL;
    if ($prune === NULL) {
      return $report + ['review_token' => $token];
    }
    if (!$token || !hash_equals($token, $prune)) {
      throw new \RuntimeException('Review changed or blocked. No deletion started.');
    }
    foreach (array_chunk($selected, 100, TRUE) as $batch) {
      $this->lease();
      $this->checkSource($type, $report);
      $this->deleteBatch($type, $batch);
    }
    $report['read_only'] = FALSE;
    $report['deleted'] = count($selected);
    $report['requires_fresh_audit'] = TRUE;
    return $report;
  }

  /**
   * Rejects source drift and any Action translations hidden by root grouping.
   */
  private function checkSource(string $type, array $report): void {
    $ceiling = $this->reader->maxId($type);
    if ($ceiling !== $report['ceiling'] || $this->reader->rootCount($type, $ceiling) !== $report['source_roots']
      || ($type === 'action' && (int) $this->source->select('node')->condition('type', $type)->countQuery()->execute()->fetchField() !== $report['source_roots'])) {
      throw new \RuntimeException('Source membership changed or Action NIDs are not one-to-one.');
    }
  }

  /**
   * Verifies absence under both the raw NID and any known source identity.
   */
  private function candidates(string $type, array $ids): array {
    $bundle = NodeSyncAdapter::MIRROR_TYPES[$type];
    $links = [];
    $queries = [
      $this->destination->select('labdoo_migrate_tracking', 't')->fields('t', ['destination_id', 'source_id', 'bundle'])
        ->condition('entity_type', 'node')->condition('destination_id', $ids, 'IN'),
      $this->destination->select(DeltaStore::SNAPSHOT, 's')->fields('s', ['destination_id', 'source_id', 'source_type'])
        ->condition('destination_id', $ids, 'IN'),
    ];
    if ($this->destination->schema()->tableExists('node__field_d7_nid')) {
      $queries[] = $this->destination->select('node__field_d7_nid', 'f')
        ->fields('f', ['entity_id', 'field_d7_nid_value'])
        ->condition('deleted', 0)->condition('entity_id', $ids, 'IN');
    }
    $blocked = $this->referenced($ids);
    foreach ($queries as $query) {
      foreach ($query->execute() as $row) {
        $nid = (int) ($row->destination_id ?? $row->entity_id);
        $sourceId = (int) ($row->source_id ?? $row->field_d7_nid_value);
        if (($row->bundle ?? $bundle) !== $bundle || ($row->source_type ?? $type) !== $type
          || $sourceId < 1 || ($type === 'action' && $nid !== $sourceId) || ($links[$nid] ?? $sourceId) !== $sourceId) {
          $blocked[$nid] = TRUE;
          continue;
        }
        $links[$nid] = $sourceId;
      }
    }
    $existing = $this->reader->existing(array_merge($ids, array_values($links)));
    $hashes = $this->candidateHashes($bundle, $ids);
    $rows = [];
    foreach ($ids as $id) {
      $sourceId = $links[$id] ?? $id;
      if (isset($hashes[$id]) && !isset($blocked[$id]) && !isset($existing[$sourceId]) && !isset($existing[$id])) {
        $rows[$id] = [$links[$id] ?? NULL, $hashes[$id]];
      }
    }
    return $rows;
  }

  /**
   * Includes even unmapped current fields, UUID and revision in the review.
   */
  private function candidateHashes(string $bundle, array $ids): array {
    $out = [];
    foreach (ReadOnlyEntityLoader::nodes($ids) as $nid => $node) {
      if ($node->bundle() !== $bundle) {
        throw new \RuntimeException('Destination bundle changed.');
      }
      $data = [];
      foreach ($node->getTranslationLanguages() as $lang => $language) {
        foreach ($node->getTranslation($lang)->getFields(FALSE) as $name => $field) {
          $data[$lang][$name] = $field->getValue();
        }
        ksort($data[$lang]);
      }
      ksort($data);
      $out[$nid] = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
    return $out;
  }

  /**
   * Protects incoming node references, including galleries and wiki links.
   */
  private function referenced(array $ids): array {
    $blocked = [];
    $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('node');
    foreach ($fields as $field) {
      if ($field->getSetting('target_type') !== 'node' || $field->isBaseField()) {
        continue;
      }
      $column = $field->getName() . '_target_id';
      $table = 'node__' . $field->getName();
      $query = $this->destination->select($table, 'f')->fields('f', [$column])->condition('deleted', 0)->condition($column, $ids, 'IN');
      $blocked += array_fill_keys($query->execute()->fetchCol(), TRUE);
    }
    if ($this->destination->schema()->tableExists('comment')) {
      $query = $this->destination->select('comment_field_data', 'c')->fields('c', ['entity_id'])->condition('entity_type', 'node')->condition('entity_id', $ids, 'IN');
      $blocked += array_fill_keys($query->execute()->fetchCol(), TRUE);
    }
    return $blocked;
  }

  /**
   * Deletes through Drupal and retires only the corresponding migration state.
   */
  private function deleteBatch(string $type, array $batch): void {
    $ids = array_keys($batch);
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $transaction = $this->destination->startTransaction();
    try {
      $this->destination->select('node', 'n')->fields('n', ['nid'])->condition('nid', $ids, 'IN')->forUpdate()->execute()->fetchCol();
      $storage->resetCache($ids);
      $nodes = $storage->loadMultiple($ids);
      if (count($nodes) !== count($ids) || $this->candidates($type, $ids) !== $batch) {
        throw new \RuntimeException('Extra nodes changed before deletion.');
      }
      $storage->delete($nodes);
      $this->destination->delete('labdoo_migrate_tracking')->condition('entity_type', 'node')
        ->condition('bundle', NodeSyncAdapter::MIRROR_TYPES[$type])->condition('destination_id', $ids, 'IN')->execute();
      $this->destination->delete(DeltaStore::SNAPSHOT)->condition('source_type', $type)->condition('destination_id', $ids, 'IN')->execute();
      $sourceIds = array_filter(array_column($batch, 0));
      if ($this->reader->existing(array_merge($ids, $sourceIds)) || $this->destination->select('node')->condition('nid', $ids, 'IN')->countQuery()->execute()->fetchField()) {
        throw new \RuntimeException('Source or destination changed during deletion.');
      }
      unset($transaction);
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw $e;
    }
  }

}
