<?php

namespace Drupal\labdoo_common\Service;

use Drupal\Core\Site\Settings;
use Drupal\geocoder\Geocoder;
use Geocoder\Model\AddressCollection;
use Geocoder\Query\GeocodeQuery;
use Psr\Log\LoggerInterface;

/**
 * Controls geocoding availability and protects provider credentials in logs.
 */
class GeocoderDecorator extends Geocoder {

  /**
   * Filters provider exceptions before Drupal dispatches them to any logger.
   */
  protected function getLogger($channel): LoggerInterface {
    return new GeocoderLogger(parent::getLogger($channel));
  }

  /**
   * {@inheritdoc}
   */
  public function geocode(GeocodeQuery|string $address, array $providers): ?AddressCollection {
    if (
      Settings::get('labdoo_geocoding_disabled', FALSE)
      || \Drupal::state()->get('labdoo_geocoding_disabled', FALSE)
      || Settings::get('labdoo_migrate_is_running', FALSE)
      || \Drupal::state()->get('labdoo_migrate_is_running', FALSE)
    ) {
      return NULL;
    }
    return parent::geocode($address, $providers);
  }

  /**
   * {@inheritdoc}
   */
  public function reverse($latitude, $longitude, array $providers): ?AddressCollection {
    if (
      Settings::get('labdoo_geocoding_disabled', FALSE)
      || \Drupal::state()->get('labdoo_geocoding_disabled', FALSE)
      || Settings::get('labdoo_migrate_is_running', FALSE)
      || \Drupal::state()->get('labdoo_migrate_is_running', FALSE)
    ) {
      return NULL;
    }
    return parent::reverse($latitude, $longitude, $providers);
  }

}
