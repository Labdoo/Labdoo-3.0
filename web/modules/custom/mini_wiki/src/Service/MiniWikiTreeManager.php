<?php

namespace Drupal\mini_wiki\Service;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\mini_wiki\MiniWikiPageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManager;
use Drupal\Core\Url;

/**
 * Provides functions to build a wiki tree.
 *
 * Developed by Natiboo <info@natiboo.es>
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.en.html GNU AFFERO GENERAL PUBLIC LICENSE
 * @link http://natiboo.es
 */
class MiniWikiTreeManager {

  /**
   * MiniWikiTreeManager constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Language\LanguageManager $languageManager
   *   The language manager.
   * @param \Drupal\Core\Database\Connection $database
   *   The database service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentAccount
   *   The current_user service.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected LanguageManager $languageManager,
    protected Connection $database,
    protected AccountProxyInterface $currentAccount,
  ) {
  }

  /**
   * Generates the link to the entity referenced by field parent.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   Entity with field parent.
   *
   * @return array|null
   *   Label and URL to the entity referenced by field parent.
   */
  public function getParentEntityUrl(ContentEntityInterface $entity): ?array {
    if ($entity->hasField('parent') && !$entity->get('parent')->isEmpty()) {
      $parentEntity = $entity->get('parent')->entity;
      if ($parentEntity && $parentEntity->access('view')) {
        $url = Url::fromRoute(
          'entity.mini_wiki_page.canonical',
          ['mini_wiki_page' => $parentEntity->id()]
        )->toString();

        return [
          'title' => $parentEntity->label(),
          'url' => $url,
        ];
      }
    }

    return NULL;
  }

  /**
   * Retrieves links to the children of the given parent node.
   *
   * @param int $entityId
   *   Node ID.
   *
   * @return array
   *   Array of links to entities that have the given node as its field parent.
   */
  public function getChildrenEntitiesUrls(int $entityId): array {
    $database = $this->database;
    $query = $database->select('mini_wiki_page_field_data', 'fd');
    $query->fields('fd', ['id', 'label']);
    $query->condition('fd.parent', $entityId);
    $query->orderBy('fd.weight');
    $query->orderBy('fd.label');
    $query->orderBy('fd.id');
    if (!$this->currentAccount->hasPermission('edit mini_wiki_page') && !$this->currentAccount->hasPermission('administer mini_wiki_page')) {
      $query->condition('fd.status', 1);
    }
    $query->condition('fd.langcode', $this->languageManager->getCurrentLanguage()->getId());
    try {
      $results = $query->execute()->fetchAll();
    }
    catch (\Exception $e) {
      return [];
    }

    if (empty($results)) {
      return [];
    }

    $links = [];

    foreach ($results as $result) {
      $url = Url::fromRoute(
        'entity.mini_wiki_page.canonical',
        ['mini_wiki_page' => $result->id]
      )->toString();
      $links[] = [
        'title' => $result->label,
        'url' => $url,
      ];
    }

    return $links;
  }

  /**
   * Builds the accessible book, current subtree or single page.
   */
  public function getContents(ContentEntityInterface $current, CacheableMetadata $cache, bool $print = FALSE, string $scope = 'book'): array {
    $langcode = $this->languageManager->getCurrentLanguage()->getId();
    $storage = $this->entityTypeManager->getStorage('mini_wiki_page');
    $cache->addCacheTags($storage->getEntityType()->getListCacheTags());
    $cache->addCacheContexts(['languages:language_interface']);
    $root = $current;
    $seen = [];
    while ($scope === 'book' && ($parent = $root->get('parent')->entity)) {
      $seen[$root->id()] = TRUE;
      if (isset($seen[$parent->id()])) {
        break;
      }
      $cache->addCacheableDependency($parent);
      if (!$parent->hasTranslation($langcode)) {
        break;
      }
      $parent = $parent->getTranslation($langcode);
      $access = $parent->access('view', $this->currentAccount, TRUE);
      $cache->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        break;
      }
      $root = $parent;
    }

    $cache->addCacheableDependency($root);
    $pages = [$root->id() => $root];
    $children = [];
    $level = $scope === 'page' ? [] : [$root->id()];
    while ($level) {
      $ids = $storage->getQuery()->accessCheck(TRUE)
        ->condition('langcode', $langcode)
        ->condition('parent', $level, 'IN', $langcode)
        ->sort('weight', 'ASC', $langcode)
        ->sort('label', 'ASC', $langcode)
        ->sort('id')->execute();
      $level = [];
      foreach ($storage->loadMultiple($ids) as $id => $page) {
        if (!$page instanceof MiniWikiPageInterface || isset($pages[$id]) || !$page->hasTranslation($langcode)) {
          continue;
        }
        $page = $page->getTranslation($langcode);
        $access = $page->access('view', $this->currentAccount, TRUE);
        $cache->addCacheableDependency($page)->addCacheableDependency($access);
        if ($access->isAllowed()) {
          $pages[$id] = $page;
          $children[$page->get('parent')->target_id][] = $id;
          $level[] = $id;
        }
      }
    }

    $entry = static function ($id) use (&$entry, $pages, $children, $current, $print): array {
      $item = [
        'url' => $pages[$id]->toUrl(),
        'title' => $pages[$id]->label(),
        'current' => (int) $id === (int) $current->id(),
        'children' => array_map($entry, $children[$id] ?? []),
      ];
      if ($print) {
        // Keep the normal field formatter, text filters and field access.
        $item['body'] = $pages[$id]->get('body')->view([
          'type' => 'text_default',
          'label' => 'hidden',
        ]);
      }
      return $item;
    };
    return [$entry($root->id())];
  }

  /**
   * Finds the previous and next readable pages in book order.
   */
  public function getAdjacentPages(ContentEntityInterface $entity): array {
    $parent_id = $entity->get('parent')->target_id;
    $siblings = $parent_id ? $this->loadVisibleChildren($parent_id) : [$entity];
    $ids = array_map(static fn(ContentEntityInterface $page) => (string) $page->id(), $siblings);
    $position = array_search((string) $entity->id(), $ids, TRUE);
    $previous = NULL;
    if ($position !== FALSE && $position > 0) {
      $previous = $siblings[$position - 1];
      $seen = [(string) $entity->id() => TRUE];
      while (!isset($seen[(string) $previous->id()])) {
        $seen[(string) $previous->id()] = TRUE;
        $children = $this->loadVisibleChildren($previous->id());
        if (!$children) {
          break;
        }
        $last = end($children);
        if (isset($seen[(string) $last->id()])) {
          break;
        }
        $previous = $last;
      }
    }
    else {
      $parent = $entity->get('parent')->entity;
      if ($parent && $parent->access('view')) {
        $previous = $parent;
      }
    }

    $children = $this->loadVisibleChildren($entity->id());
    $next = $children[0] ?? NULL;
    $page = $entity;
    $seen = [];
    while (!$next && $page && !isset($seen[(string) $page->id()])) {
      $seen[(string) $page->id()] = TRUE;
      if (!$page->get('parent')->target_id) {
        break;
      }
      $siblings = $this->loadVisibleChildren($page->get('parent')->target_id);
      $ids = array_map(static fn(ContentEntityInterface $sibling) => (string) $sibling->id(), $siblings);
      $position = array_search((string) $page->id(), $ids, TRUE);
      if ($position !== FALSE && isset($siblings[$position + 1])) {
        $next = $siblings[$position + 1];
        break;
      }
      $page = $page->get('parent')->entity;
      if ($page && !$page->access('view')) {
        break;
      }
    }

    return ['previous' => $previous, 'next' => $next];
  }

  /**
   * Loads readable siblings in their configured order and current language.
   *
   * @return \Drupal\mini_wiki\MiniWikiPageInterface[]
   *   The visible pages in their current display language.
   */
  protected function loadVisibleChildren(?string $parent_id): array {
    $storage = $this->entityTypeManager->getStorage('mini_wiki_page');
    $query = $storage->getQuery()->accessCheck(TRUE);
    if ($parent_id) {
      $query->condition('parent', $parent_id);
    }
    else {
      $query->notExists('parent');
    }
    $langcode = $this->languageManager->getCurrentLanguage()->getId();
    $ids = $query->condition('langcode', $langcode)
      ->sort('weight')->sort('label')->sort('id')->execute();
    $pages = [];
    foreach ($storage->loadMultiple($ids) as $page) {
      if (!$page instanceof MiniWikiPageInterface) {
        throw new \UnexpectedValueException('Mini Wiki storage returned an incompatible page.');
      }
      if ($page->hasTranslation($langcode)) {
        $page = $page->getTranslation($langcode);
      }
      if ($page->access('view')) {
        $pages[] = $page;
      }
    }
    return $pages;
  }

}
