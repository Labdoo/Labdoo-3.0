<?php

declare(strict_types=1);

namespace Drupal\mini_wiki\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\mini_wiki\MiniWikiPageInterface;
use Drupal\mini_wiki\Service\MiniWikiTreeManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adapts Book's standalone HTML export to the translated Mini Wiki tree.
 */
final class BookExportController implements ContainerInjectionInterface {

  /**
   * Constructs the wiki export controller.
   */
  public function __construct(
    private readonly MiniWikiTreeManager $tree,
    private readonly LanguageManagerInterface $languages,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('mini_wiki.tree_manager'),
      $container->get('language_manager'),
      $container->get('renderer'),
    );
  }

  /**
   * Exports the whole accessible book, including when opened from a chapter.
   */
  public function export(MiniWikiPageInterface $mini_wiki_page): CacheableResponse {
    $langcode = $this->languages->getCurrentLanguage()->getId();
    if (!$mini_wiki_page->hasTranslation($langcode)) {
      throw new NotFoundHttpException();
    }
    $page = $mini_wiki_page->getTranslation($langcode);
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['user.permissions', 'languages:language_content']);
    $contents = $this->tree->getContents($page, $cache, TRUE);
    $build = [
      '#theme' => 'book_export_html__mini_wiki',
      '#title' => $contents[0]['title'],
      '#contents' => $contents,
      '#depth' => 1,
    ];
    $cache->applyTo($build);
    $response = new CacheableResponse((string) $this->renderer->renderRoot($build));
    $response->addCacheableDependency(CacheableMetadata::createFromRenderArray($build));
    return $response;
  }

}
