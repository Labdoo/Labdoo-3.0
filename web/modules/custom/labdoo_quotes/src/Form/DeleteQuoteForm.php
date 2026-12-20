<?php

declare(strict_types=1);

namespace Drupal\labdoo_quotes\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\labdoo_quotes\QuoteStore;
use Drupal\labdoo_quotes\QuoteCatalog;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Confirms permanent removal of a quote and its translations.
 */
final class DeleteQuoteForm extends ConfirmFormBase {

  /**
   * The quote shown in the confirmation.
   */
  private string $text;

  /**
   * Constructs the confirmation form.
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
    return new static($container->get('labdoo_quotes.store'), $container->get('labdoo_quotes.catalog'), $container->get('language_manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'labdoo_quote_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Delete “@quote” and all its translations?', ['@quote' => $this->text], ['context' => QuoteCatalog::CONTEXT]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('labdoo_quotes.manage');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $quote_id = ''): array {
    $entry = $this->catalog->entries()[$quote_id] ?? NULL;
    if (!$entry) {
      throw new NotFoundHttpException();
    }
    $this->text = $entry['texts'][$this->languages->getCurrentLanguage()->getId()] ?? reset($entry['texts']);
    $form_state->set('quote_id', $quote_id);
    $form_state->set('bundled', $entry['bundled']);
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->store->delete($form_state->get('quote_id'), $form_state->get('bundled'));
    $this->messenger()->addStatus($this->t('Quote deleted.', [], ['context' => QuoteCatalog::CONTEXT]));
    $form_state->setRedirect('labdoo_quotes.manage');
  }

}
