<?php

declare(strict_types=1);

namespace Drupal\labdoo_quotes\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\labdoo_quotes\QuoteCatalog;
use Drupal\labdoo_quotes\QuoteStore;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Edits the multilingual header quote catalog.
 */
final class QuoteForm extends FormBase {

  /**
   * Constructs the editorial form.
   */
  public function __construct(
    private QuoteStore $store,
    private QuoteCatalog $catalog,
    private LanguageManagerInterface $languages,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('labdoo_quotes.store'),
      $container->get('labdoo_quotes.catalog'),
      $container->get('language_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'labdoo_quote_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $quote_id = 'new'): array {
    $editing = $quote_id !== 'new';
    $entries = $this->catalog->entries();
    $entry = $editing ? ($entries[$quote_id] ?? NULL) : [];
    if ($entry === NULL) {
      throw new NotFoundHttpException();
    }
    $form_state->set('quote_id', $quote_id);
    $language = $this->languages->getCurrentLanguage()->getId();
    $languages = $this->languages->getLanguages();
    $primary = $language;
    if ($editing && !isset($entry['texts'][$language])) {
      $primary = array_key_first(array_intersect_key($entry['texts'], $languages)) ?? $language;
    }
    $editor = [
      '#type' => 'fieldset',
      '#title' => $editing ? $this->t('Edit quote', [], ['context' => QuoteCatalog::CONTEXT]) : $this->t('Add a quote', [], ['context' => QuoteCatalog::CONTEXT]),
    ];
    $editor['translations'] = [
      '#type' => 'details',
      '#title' => $this->t('Other languages', [], ['context' => QuoteCatalog::CONTEXT]),
      '#attributes' => ['class' => ['translations']],
      '#description' => $this->t('The quote appears only in languages with a translation.', [], ['context' => QuoteCatalog::CONTEXT]),
      '#weight' => 1,
    ];
    foreach ($languages as $code => $item) {
      $field = [
        '#type' => 'textfield',
        '#title' => $this->t('Quote (@language)', ['@language' => $item->getName()], ['context' => QuoteCatalog::CONTEXT]),
        '#parents' => ['texts', $code],
        '#default_value' => $entry['texts'][$code] ?? '',
        '#maxlength' => 300,
        '#attributes' => ['dir' => 'auto'],
      ];
      if ($code === $primary) {
        $editor['primary'] = $field + [
          '#weight' => 0,
          '#description' => $this->t('Enter plain text without surrounding quotation marks.', [], ['context' => QuoteCatalog::CONTEXT]),
        ];
      }
      else {
        $editor['translations'][$code] = $field;
      }
    }
    $editor['author'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Author'),
      '#required' => TRUE,
      '#maxlength' => 100,
      '#default_value' => $entry['author'] ?? '',
      '#weight' => 2,
    ];
    $editor['source'] = [
      '#type' => 'url',
      '#title' => $this->t('Source URL', [], ['context' => QuoteCatalog::CONTEXT]),
      '#description' => $this->t('Link to the original work or speech using HTTPS.', [], ['context' => QuoteCatalog::CONTEXT]),
      '#required' => TRUE,
      '#maxlength' => 2048,
      '#default_value' => $entry['source'] ?? '',
      '#weight' => 3,
    ];
    $editor['published'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Include in the header rotation', [], ['context' => QuoteCatalog::CONTEXT]),
      '#default_value' => $entry['published'] ?? TRUE,
      '#weight' => 4,
    ];
    $editor['actions'] = ['#type' => 'actions', '#weight' => 5];
    $editor['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save quote', [], ['context' => QuoteCatalog::CONTEXT]),
      '#button_type' => 'primary',
    ];
    if ($editing) {
      $editor['actions']['cancel'] = Link::createFromRoute($this->t('Cancel'), 'labdoo_quotes.manage')->toRenderable();
    }
    $form['editor'] = $editor;
    $form['quotes'] = $this->listing($language, $entries);
    return $form;
  }

  /**
   * Lists published and unpublished editorial quotes.
   */
  private function listing(string $language, array $entries): array {
    $table = [
      '#type' => 'table',
      '#caption' => $this->t('Site quotes', [], ['context' => QuoteCatalog::CONTEXT]),
      '#header' => [
        $this->t('Quote', [], ['context' => QuoteCatalog::CONTEXT]),
        $this->t('Author'),
        $this->t('Languages'),
        $this->t('Status'),
        $this->t('Operations'),
      ],
      '#empty' => $this->t('No quotes have been added yet.', [], ['context' => QuoteCatalog::CONTEXT]),
    ];
    foreach ($entries as $id => $quote) {
      $params = ['quote_id' => $id];
      $table[$id] = [
        'text' => ['#plain_text' => $quote['texts'][$language] ?? reset($quote['texts'])],
        'author' => ['#plain_text' => $quote['author']],
        'languages' => ['#plain_text' => implode(', ', array_keys($quote['texts']))],
        'status' => ['#markup' => $quote['published'] ? $this->t('Published') : $this->t('Unpublished')],
        'operations' => [
          '#theme' => 'links',
          '#links' => [
            'edit' => ['title' => $this->t('Edit'), 'url' => Url::fromRoute('labdoo_quotes.manage', $params)],
            'delete' => ['title' => $this->t('Delete'), 'url' => Url::fromRoute('labdoo_quotes.delete', $params)],
          ],
        ],
      ];
    }
    return $table;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $source = $form_state->getValue('source');
    if (!filter_var($source, FILTER_VALIDATE_URL) || parse_url($source, PHP_URL_SCHEME) !== 'https' || parse_url($source, PHP_URL_USER) !== NULL) {
      $form_state->setErrorByName('source', $this->t('Enter an HTTPS source URL without login details.', [], ['context' => QuoteCatalog::CONTEXT]));
    }
    if (trim($form_state->getValue('author')) === '') {
      $form_state->setErrorByName('author', $this->t('Enter an author.', [], ['context' => QuoteCatalog::CONTEXT]));
    }
    $texts = array_intersect_key($form_state->getValue('texts'), $this->languages->getLanguages());
    $texts = array_filter(array_map('trim', $texts), static fn(string $text): bool => $text !== '');
    if (!$texts) {
      $form_state->setError($form['editor']['primary'], $this->t('Enter a quote in at least one language.', [], ['context' => QuoteCatalog::CONTEXT]));
    }
    $form_state->setValue('texts', $texts);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = $form_state->get('quote_id');
    $texts = $form_state->getValue('texts');
    if ($id === 'new') {
      $id = bin2hex(random_bytes(16));
    }
    else {
      $entry = $this->catalog->entries()[$id] ?? NULL;
      if (!$entry) {
        throw new NotFoundHttpException();
      }
      // Preserve translations for languages temporarily disabled on this site.
      $texts += array_diff_key($entry['texts'], $this->languages->getLanguages());
    }
    $author = trim($form_state->getValue('author'));
    $this->store->save($id, [
      'bundled' => $entry['bundled'] ?? FALSE,
      'authors' => $author === ($entry['author'] ?? NULL) ? ($entry['authors'] ?? []) : [],
      'texts' => $texts,
      'author' => $author,
      'source' => $form_state->getValue('source'),
      'published' => (bool) $form_state->getValue('published'),
    ]);
    $this->messenger()->addStatus($this->t('Quote saved.', [], ['context' => QuoteCatalog::CONTEXT]));
    $form_state->setRedirect('labdoo_quotes.manage');
  }

}
