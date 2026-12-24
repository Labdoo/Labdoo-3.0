<?php

declare(strict_types=1);

namespace Drupal\labdoo_edoovillage\EventSubscriber;

use Drupal\address\Event\AddressEvents;
use Drupal\address\Event\AddressFormatEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds Ghanaian postcode and digital address support.
 */
final class GhanaAddressFormatSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [AddressEvents::ADDRESS_FORMAT => 'addGhanaPostcode'];
  }

  /**
   * Supports the postcode and its optional four-digit location suffix.
   *
   * See https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/ghaEn.pdf.
   */
  public function addGhanaPostcode(AddressFormatEvent $event): void {
    $definition = $event->getDefinition();
    if ($definition['country_code'] !== 'GH' || str_contains($definition['format'], '%postalCode')) {
      return;
    }
    $definition['format'] = str_contains($definition['format'], '%locality')
      ? str_replace('%locality', '%locality %postalCode', $definition['format'])
      : $definition['format'] . "\n%postalCode";
    $definition['postal_code_pattern'] = '[A-Z][A-Z0-9]-\d{3,4}(?:-\d{4})?';
    $event->setDefinition($definition);
  }

}
