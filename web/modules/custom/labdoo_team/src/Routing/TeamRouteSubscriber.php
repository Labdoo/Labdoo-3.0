<?php

declare(strict_types=1);

namespace Drupal\labdoo_team\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adds membership checks alongside the existing Drupal access requirements.
 */
final class TeamRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Views registers its page routes at priority -175.
    return [RoutingEvents::ALTER => ['onAlterRoutes', -200]];
  }

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach (['node.add', 'view.team_members.page_1', 'view.team_tasks.page_1'] as $name) {
      $collection->get($name)?->setRequirement('_labdoo_team_access', 'TRUE');
    }
  }

}
