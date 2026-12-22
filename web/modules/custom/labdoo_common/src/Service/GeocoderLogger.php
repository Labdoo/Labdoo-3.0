<?php

declare(strict_types=1);

namespace Drupal\labdoo_common\Service;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * Logs fixed diagnostics instead of provider requests and response bodies.
 */
final class GeocoderLogger extends AbstractLogger {

  /**
   * Constructs the logger for the geocoder channel.
   */
  public function __construct(private readonly LoggerInterface $logger) {}

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    // Both the exception and its context may include keys or private addresses.
    $text = (string) $message;
    $summary = match (TRUE) {
      str_starts_with($text, 'API access denied.') => 'Geocoding request denied by the provider.',
      str_starts_with($text, 'API key is invalid'),
      str_starts_with($text, 'Invalid client ID / API Key') => 'Geocoding credentials are invalid.',
      str_starts_with($text, 'Daily quota exceeded') => 'Geocoding quota exceeded.',
      str_starts_with($text, 'Unable to geocode '),
      str_starts_with($text, 'Unable to reverse geocode ') => 'Geocoding returned no results.',
      default => 'Geocoding request failed.',
    };
    $this->logger->log($level, $summary);
  }

}
