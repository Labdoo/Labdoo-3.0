<?php

namespace Drupal\labdoo_global_action\Service\ActionGenerator;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;

/**
 * Dootronic action generator.
 *
 * Developed by Natiboo <info@natiboo.es>
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.en.html GNU AFFERO GENERAL PUBLIC LICENSE
 * @link http://natiboo.es
 */
class DootronicActionGenerator extends AbstractActionGenerator implements ActionGeneratorInterface {

  /**
   * The current route, when generating actions during web requests.
   */
  private ?RouteMatchInterface $routeMatch = NULL;

  /**
   * Supplies the route used to distinguish bulk imports from ordinary edits.
   */
  public function setRouteMatch(RouteMatchInterface $routeMatch): void {
    $this->routeMatch = $routeMatch;
  }

  /**
   * {@inheritDoc}
   */
  public function generate(
    NodeInterface $entity,
    NodeInterface $globalAction,
  ): void {
    // Both import and school updates can involve devices without coordinates.
    if (!$this->isBulkUpdate($entity) && !$this->preConditions($entity)) {
      return;
    }

    $city = '';
    $countryCode = '';
    $location = $entity->hasField('field_locations') ? ($entity->get('field_locations')->getValue()[0] ?? []) : [];
    $this->resolveLocalGeoData($entity, $location, $city, $countryCode);
    $country = $this->getCountryName($countryCode);

    // New Dootronic.
    if ($entity->getOriginal() === NULL) {
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'was tagged',
        'laptop-simple.png',
        20,
        $location
      );

      return;
    }

    // Each successful JSON import needs one activity, even for metadata edits.
    if ($this->isJsonImport()) {
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'was updated',
        'laptop-simple.png',
        20,
        $location
      );
      return;
    }

    // Discard no-workflow updates.
    $status = $entity->hasField('field_dootronic_status') ? $entity->get('field_dootronic_status')->value : NULL;
    $prevStatus = $entity->getOriginal()->hasField('field_dootronic_status') ? $entity->getOriginal()->get('field_dootronic_status')->value : NULL;
    if ($prevStatus === $status) {
      return;
    }

    // Laptop sanitized.
    if (
      ($prevStatus === 'S0' || $prevStatus === 'S1')
      && ($status === 'S2' || $status === 'S3')
    ) {
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'was sanitized',
        'laptop-sanitized.png',
        31,
        $location
      );

      return;
    }

    // We take the location from the Edoovillage.
    if ($status === 'S4' || $status === 'T1') {
      $edooVillage = $entity->hasField('field_edoovillage_destination') ? $entity->get('field_edoovillage_destination')->entity : NULL;
      if (!$edooVillage instanceof NodeInterface) {
        return;
      }

      if ($edooVillage->hasField('field_locations')) {
        $location = $edooVillage->get('field_locations')->getValue()[0] ?? [];
      }
      elseif ($edooVillage->hasField('field_location')) {
        $location = $edooVillage->get('field_location')->getValue()[0] ?? [];
      }
      else {
        $location = [];
      }

      $this->resolveLocalGeoData($edooVillage, $location, $city, $countryCode);
      $country = $this->getCountryName($countryCode);
    }

    // Laptop delivered.
    if ($status === 'S4') {
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'was delivered to an edoovillage',
        'laptop-delivered.png',
        31,
        $location
      );

      return;
    }

    if ($status === 'T1') {
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'has started its journey to an edoovillage',
        'laptop-dootripped.png',
        34,
        $location
      );

      return;
    }

    if ($status === 'S6') {
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'has been recycled',
        'laptop-recycled.png',
        27,
        $location
      );
    }
    elseif (!empty($entity->labdoo_related_status_change)) {
      // Preserve specific workflow messages and cover all other transitions.
      $this->tagGlobalAction(
        $entity,
        $globalAction,
        $city,
        $country,
        $countryCode,
        'was updated',
        'laptop-simple.png',
        20,
        $location
      );
    }
  }

  /**
   * Checks the preconditions of this action.
   *
   * @param \Drupal\node\NodeInterface $entity
   *   The entity.
   *
   * @return bool
   *   TRUE if the preconditions match, otherwise FALSE.
   */
  protected function preConditions(NodeInterface $entity): bool {
    return $entity->hasField('field_locations') && !empty($entity->get('field_locations')->getValue());
  }

  /**
   * Identifies updates submitted through the JSON importer.
   */
  private function isJsonImport(): bool {
    return $this->routeMatch?->getRouteName() === 'labdoo_dootronics.update_dootronics';
  }

  /**
   * Both bulk workflows attribute the activity to the current revision.
   */
  private function isBulkUpdate(NodeInterface $entity): bool {
    return !empty($entity->labdoo_related_status_change) || $this->isJsonImport();
  }

  /**
   * Tags a global action.
   *
   * @param \Drupal\node\NodeInterface $entity
   *   The entity.
   * @param \Drupal\node\NodeInterface $globalAction
   *   The global action entity.
   * @param string|null $city
   *   The city.
   * @param string $country
   *   The country.
   * @param string $countryCode
   *   The country code.
   * @param string $action
   *   The action.
   * @param string $picture
   *   The picture.
   * @param int $pictureWidth
   *   The rendered picture width.
   * @param array $location
   *   The geolocation.
   *
   * @return void
   *   The resulting value.
   */
  protected function tagGlobalAction(
    NodeInterface $entity,
    NodeInterface $globalAction,
    ?string $city,
    string $country,
    string $countryCode,
    string $action,
    string $picture,
    int $pictureWidth,
    $location,
  ): void {
    $title = sprintf('Laptop %s %s', $entity->label(), $action);
    $place = implode(', ', array_filter([$city, $countryCode !== '' ? $country : '']));
    if ($place !== '') {
      $title .= ' in ' . $place;
    }

    $body = $this->buildActionBody(
      (int) $entity->id(),
      $title,
      $picture,
      $pictureWidth
    );

    $actor = $entity->getOwnerId();
    $created = $entity->getCreatedTime();
    if ($this->isBulkUpdate($entity)) {
      $actor = $entity->getRevisionUserId();
      $created = $entity->getRevisionCreationTime();
      $globalAction->setOwnerId($actor);
    }
    $this->setGlobalAttributes(
      $globalAction,
      'Dooject',
      $title,
      $body,
      $this->referenceNodeId($entity, 'field_edoovillage_destination'),
      $this->referenceNodeId($entity, $entity->hasField('field_hub_laptop') ? 'field_hub_laptop' : 'field_hub'),
      $actor,
      $location,
      $city ?? '',
      $countryCode,
      $created,
      $entity->get('changed')->value
    );
    // Distinct bulk revisions can share a title and city.
    if ($this->isBulkUpdate($entity)) {
      $globalAction->set('field_stream_it', TRUE);
    }
  }

}
