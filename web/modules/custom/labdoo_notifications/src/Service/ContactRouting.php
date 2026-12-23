<?php

declare(strict_types=1);

namespace Drupal\labdoo_notifications\Service;

use CommerceGuys\Addressing\Country\CountryRepositoryInterface;
use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Locale\CountryManagerInterface;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Assigns a route on completion and resolves it read-only for email tokens.
 */
final class ContactRouting {

  public const CONFIG = 'labdoo_notifications.contact_routing';

  /**
   * Constructs the contact router.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ContactRoutingStore $store,
    private readonly CountryManagerInterface $countryManager,
    private readonly CountryRepositoryInterface $countries,
    private readonly LanguageManagerInterface $languages,
    private readonly EmailValidatorInterface $validator,
  ) {}

  /**
   * Resolves current Webform labels, ISO codes and other site languages.
   */
  public function countryCode(string $value): ?string {
    $value = mb_strtolower(trim($value));
    if ($value === '') {
      return NULL;
    }
    $code = strtoupper($value);
    $list = $this->countryManager->getList();
    if (isset($list[$code])) {
      return $code;
    }
    foreach ($list as $iso => $name) {
      if (mb_strtolower((string) $name) === $value) {
        return $iso;
      }
    }
    if (strlen($code) === 3) {
      foreach ($this->countries->getAll('en') as $country) {
        if ($country->getThreeLetterCode() === $code) {
          return $country->getCountryCode();
        }
      }
    }
    $locales = array_unique(['en', 'de', 'es', ...array_keys($this->languages->getLanguages())]);
    foreach ($locales as $locale) {
      foreach ($this->countries->getList($locale) as $iso => $name) {
        if (mb_strtolower($name) === $value) {
          return $iso;
        }
      }
    }
    return NULL;
  }

  /**
   * Records only the routing decision, never the requester's personal data.
   */
  public function complete(WebformSubmissionInterface $submission): void {
    if ($submission->bundle() !== 'contact_labdoo' || !$submission->id() || $submission->getState() !== WebformSubmissionInterface::STATE_COMPLETED) {
      return;
    }
    $settings = $this->configFactory->get(self::CONFIG)->get();
    if (empty($settings['general'])) {
      return;
    }
    $key = 'submission.' . $submission->id();
    $state = $this->store->lockAndRead($key);
    if (isset($state[$key])) {
      return;
    }
    $counter = $state['counter'] ?? 0;
    $route = $this->resolve($submission->getData(), $settings, $counter);
    $changes = [$key => $route];
    if ($route['rotated']) {
      $changes['counter'] = $counter + 1;
    }
    $this->store->setMultiple($changes);
  }

  /**
   * Removes the assignment with the submission, leaving the counter intact.
   */
  public function forget(WebformSubmissionInterface $submission): void {
    $this->store->delete('submission.' . $submission->id());
  }

  /**
   * Returns delivery details without allocating a turn during token previews.
   */
  public function delivery(WebformSubmissionInterface $submission): ?array {
    $route = $this->store->get('submission.' . $submission->id());
    $data = $submission->getData();
    if (!$route) {
      $settings = $this->configFactory->get(self::CONFIG)->get();
      if (empty($settings['general'])) {
        return NULL;
      }
      $route = $this->resolve($data, $settings, $this->store->get('counter', 0));
    }
    $to = $route['general'];
    $requester = $data['email_address'] ?? '';
    $special = $route['special'] && is_string($requester) && $this->validator->isValid($requester);
    if ($special) {
      $to[] = $requester;
    }
    $recipients = [];
    foreach (array_merge($to, $route['responders']) as $email) {
      $recipients[strtolower($email)] ??= $email;
    }
    return [
      'to' => implode(',', $recipients),
      'special' => $special,
      'responder' => implode(', ', $route['responders'] ?: $route['general']),
    ];
  }

  /**
   * City aliases take precedence over countries, then the volunteer pool.
   */
  private function resolve(array $data, array $settings, int $counter): array {
    $address = $data['country'] ?? '';
    $country = is_array($address) ? ($address['country'] ?? '') : $address;
    $city = trim($data['city'] ?? '');
    if ($city === '' && is_array($address)) {
      $city = trim($address['city'] ?? '');
    }
    $responders = $this->regionalRecipients($settings, mb_strtolower($city), $country);
    $pool = $settings['volunteers'];
    $rotated = !$responders && $settings['rotation_enabled'] && $pool;
    if ($rotated) {
      $responders = [$pool[$counter % count($pool)]];
    }
    $reason = $data['the_reason_you_are_contacting_labdoo_org'] ?? $data['category'] ?? '';
    return [
      'general' => $settings['general'],
      'responders' => $responders,
      'rotated' => $rotated,
      'special' => $settings['laptop_enabled']
        && (string) $reason === $settings['laptop_reason']
        && ($rotated || $settings['laptop_scope'] === 'all'),
    ];
  }

  /**
   * Accepts human-readable rules from imports as well as canonical form values.
   */
  private function regionalRecipients(array $settings, string $city, string $country): array {
    if ($city !== '') {
      foreach ($settings['cities'] as $rule) {
        if (mb_strtolower(trim($rule['match'])) === $city) {
          return $rule['emails'];
        }
      }
    }
    $code = $this->countryCode($country);
    if ($code !== NULL) {
      foreach ($settings['countries'] as $rule) {
        if ($code === $this->countryCode($rule['match'])) {
          return $rule['emails'];
        }
      }
    }
    return [];
  }

}
