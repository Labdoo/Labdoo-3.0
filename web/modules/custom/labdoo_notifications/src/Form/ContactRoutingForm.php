<?php

declare(strict_types=1);

namespace Drupal\labdoo_notifications\Form;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\labdoo_notifications\Service\ContactRouting;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures the contact Webform's recipients and laptop reply policy.
 */
final class ContactRoutingForm extends ConfigFormBase {

  /**
   * The contact router.
   */
  protected ContactRouting $router;

  /**
   * The email validator.
   */
  protected EmailValidatorInterface $validator;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->router = $container->get('labdoo_notifications.contact_routing');
    $form->validator = $container->get('email.validator');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'labdoo_notifications_contact_routing';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [ContactRouting::CONFIG];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(ContactRouting::CONFIG);
    $form['general'] = [
      '#type' => 'textfield',
      '#title' => $this->t('General contact addresses'),
      '#description' => $this->t('Comma-separated addresses included on every routed message. These are the only recipients when no rule matches and rotation is off.'),
      '#default_value' => implode(', ', $config->get('general') ?? []),
      '#maxlength' => 1024,
      '#required' => TRUE,
    ];
    $form['rotation_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Rotate volunteers when no regional rule matches'),
      '#default_value' => $config->get('rotation_enabled'),
    ];
    $form['volunteers'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Volunteer rotation order'),
      '#description' => $this->t('Enter one email address per line. Each unmatched submission takes one turn.'),
      '#default_value' => implode("\n", $config->get('volunteers') ?? []),
      '#rows' => 4,
    ];
    foreach (['countries', 'cities'] as $key) {
      $lines = [];
      foreach ($config->get($key) ?? [] as $rule) {
        $lines[] = $rule['match'] . ' = ' . implode(', ', $rule['emails']);
      }
      $form[$key] = [
        '#type' => 'textarea',
        '#title' => $key === 'cities' ? $this->t('City rules') : $this->t('Country rules'),
        '#description' => $key === 'cities'
          ? $this->t('Enter one city or alias per line, e.g. Queens, New York = hub@example.org. City matches ignore case and override country rules.')
          : $this->t('Enter one country per line, e.g. DE = first@example.org, second@example.org. Country names are saved as two-letter ISO codes.'),
        '#default_value' => implode("\n", $lines),
        '#rows' => max(5, count($lines)),
      ];
    }
    $form['laptop_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Ask laptop requesters for more information'),
      '#description' => $this->t('Replace the regional notification with a reply to the requester, general addresses and responders. The standard acknowledgment is still sent.'),
      '#default_value' => $config->get('laptop_enabled'),
    ];
    $form['laptop_reason'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Webform reason value for laptop requests'),
      '#description' => $this->t('Use the stored option key. The Contact Labdoo form uses 4 for educational project requests.'),
      '#default_value' => $config->get('laptop_reason'),
      '#required' => TRUE,
    ];
    $form['laptop_scope'] = [
      '#type' => 'select',
      '#title' => $this->t('Send the additional reply for'),
      '#options' => [
        'fallback' => $this->t('Laptop requests assigned to a rotating volunteer'),
        'all' => $this->t('All laptop requests'),
      ],
      '#default_value' => $config->get('laptop_scope'),
      '#required' => TRUE,
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $rotation = (bool) $form_state->getValue('rotation_enabled');
    $settings = [
      'general' => $this->addresses($form_state, 'general', $form_state->getValue('general')),
      'rotation_enabled' => $rotation,
      'laptop_enabled' => (bool) $form_state->getValue('laptop_enabled'),
      'laptop_reason' => trim($form_state->getValue('laptop_reason')),
      'laptop_scope' => $form_state->getValue('laptop_scope'),
    ];
    foreach (['volunteers', 'countries', 'cities'] as $key) {
      $rules = [];
      foreach (preg_split('/\R/u', $form_state->getValue($key)) as $line) {
        if (trim($line) === '') {
          continue;
        }
        if ($key === 'volunteers') {
          $emails = $this->addresses($form_state, $key, $line);
          if (count($emails) !== 1) {
            $form_state->setErrorByName($key, $this->t('Enter one volunteer per line.'));
            continue;
          }
          $match = strtolower($emails[0]);
          $rule = $emails[0];
        }
        else {
          [$name, $targets] = array_pad(explode('=', $line, 2), 2, '');
          $match = $key === 'countries' ? $this->router->countryCode($name) : mb_strtolower(trim($name));
          $rule = ['match' => $match, 'emails' => $this->addresses($form_state, $key, $targets)];
        }
        if (!$match || isset($rules[$match])) {
          $form_state->setErrorByName($key, $this->t('Invalid or duplicate entry %line.', ['%line' => $line]));
          continue;
        }
        $rules[$match] = $rule;
      }
      $settings[$key] = array_values($rules);
    }
    if ($rotation && !$settings['volunteers']) {
      $form_state->setErrorByName('volunteers', $this->t('Enter at least one volunteer or disable rotation.'));
    }
    $form_state->set('routing', $settings);
  }

  /**
   * Validates all addresses before allowing the configuration to be saved.
   */
  private function addresses(FormStateInterface $state, string $key, string $value): array {
    $emails = array_map('trim', explode(',', $value));
    foreach ($emails as $email) {
      if (!$this->validator->isValid($email)) {
        $state->setErrorByName($key, $this->t('Enter valid email addresses. Check %value.', ['%value' => $value]));
      }
    }
    return $emails;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config(ContactRouting::CONFIG);
    foreach ($form_state->get('routing') as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    parent::submitForm($form, $form_state);
  }

}
