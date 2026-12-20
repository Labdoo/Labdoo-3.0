<?php

namespace Drupal\labdoo_quotes;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;

/**
 * Provides sourced quotes translated through Drupal's interface translator.
 */
final class QuoteCatalog {

  public const CONTEXT = 'Labdoo education quotes';

  /**
   * Constructs the quote catalog.
   */
  public function __construct(
    private readonly ModuleExtensionList $modules,
    private readonly TranslationInterface $translation,
    private readonly LanguageManagerInterface $languages,
    private readonly QuoteStore $store,
  ) {}

  /**
   * Returns published quotes with text in the requested language only.
   */
  public function all(?string $langcode = NULL): array {
    $langcode ??= $this->languages->getCurrentLanguage()->getId();
    $quotes = [];
    foreach ($this->entries($langcode) as $id => $entry) {
      if ($entry['published'] && isset($entry['texts'][$langcode])) {
        $quotes[] = [
          'id' => (string) $id,
          'text' => $entry['texts'][$langcode],
          'author' => $entry['authors'][$langcode] ?? $entry['author'],
          'source' => $entry['source'],
        ];
      }
    }
    return $quotes;
  }

  /**
   * Combines defaults and editorial changes without resurrecting deleted items.
   *
   * Only the editor needs to load every language at once.
   */
  public function entries(?string $langcode = NULL): array {
    $codes = $langcode === NULL ? array_keys($this->languages->getLanguages()) : [$langcode];
    $path = DRUPAL_ROOT . '/' . $this->modules->getPath('labdoo_quotes') . '/quotes.json';
    $defaults = json_decode(file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    $saved = $this->store->all();
    $entries = [];
    foreach ($defaults as $quote) {
      $id = $quote['id'];
      if (isset($saved[$id])) {
        $entries[$id] = $saved[$id];
        continue;
      }
      $entry = [
        'author' => $quote['author'],
        'source' => $quote['source'],
        'published' => TRUE,
        'bundled' => TRUE,
      ];
      foreach ($codes as $code) {
        $options = ['context' => self::CONTEXT, 'langcode' => $code];
        $entry['texts'][$code] = (string) $this->translation->translate($quote['text'], [], $options);
        $entry['authors'][$code] = (string) $this->translation->translate($quote['author'], [], $options);
      }
      $entries[$id] = $entry;
    }
    return array_filter($entries + $saved, static fn(array $entry): bool => empty($entry['deleted']));
  }

  /**
   * Selects a random quote, excluding the previous quote when it is known.
   */
  public function random(string $langcode, ?string $previous = NULL): ?array {
    $quotes = $this->all($langcode);
    if (!$quotes) {
      return NULL;
    }
    $choices = array_values(array_filter($quotes, static fn(array $quote) => $quote['id'] !== $previous));
    $choices = $choices ?: $quotes;
    return $choices[random_int(0, count($choices) - 1)];
  }

  /**
   * Builds a cacheable translated fallback and a no-cache AJAX endpoint URL.
   */
  public function build(array $attributes = []): array {
    $language = $this->languages->getCurrentLanguage(LanguageInterface::TYPE_INTERFACE);
    $quotes = $this->all($language->getId());
    $cache = [
      'contexts' => ['languages:language_interface'],
      'tags' => ['locale', 'config:core.extension', QuoteStore::CACHE_TAG],
    ];
    if (!$quotes) {
      return ['#cache' => $cache];
    }
    $attributes += [
      'lang' => $language->getId(),
      'dir' => $language->getDirection(),
      'data-quote-pending' => '',
      'data-quote-url' => Url::fromRoute('labdoo_quotes.random', ['langcode' => $language->getId()], [
        'language' => $language,
      ])->toString(),
    ];
    $bootstrap = file_get_contents(DRUPAL_ROOT . '/' . $this->modules->getPath('labdoo_quotes') . '/js/request-early.js');
    $bootstrap .= '(' . Json::encode($attributes['data-quote-url']) . ', ' . Json::encode($quotes[0]['id']) . ', ' . Json::encode($quotes) . ');';
    // The small observer must run before parsing the quote, without another
    // render-blocking script download on every new browser cache.
    $bootstrap .= file_get_contents(DRUPAL_ROOT . '/' . $this->modules->getPath('labdoo_quotes') . '/js/quotes.js');
    return [
      '#theme' => 'labdoo_education_quote',
      '#quote' => $quotes[0],
      '#attributes' => $attributes,
      '#langcode' => $language->getId(),
      '#attached' => [
        'library' => ['labdoo_quotes/quotes'],
        'html_head' => [[
          [
            '#tag' => 'script',
            '#attributes' => ['data-labdoo-quote-catalog' => $language->getId()],
            '#value' => Markup::create($bootstrap),
            '#weight' => -100,
          ],
          'labdoo_quote_request_' . $language->getId(),
        ]],
      ],
      '#cache' => $cache,
    ];
  }

}
