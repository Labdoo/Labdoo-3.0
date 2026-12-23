<?php

declare(strict_types=1);

namespace Drupal\labdoo_team\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\labdoo_team\Service\MembershipManager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Checks the team in the requested action, including requests after leaving.
 */
final class TeamAccess implements AccessInterface {

  public function __construct(
    private readonly MembershipManager $membership,
  ) {}

  /**
   * Checks the current team without granting any additional Drupal permissions.
   */
  public function access(RouteMatchInterface $route_match, AccountInterface $account, ?Request $request = NULL): AccessResultInterface {
    $creating = $route_match->getRouteName() === 'node.add';
    if ($creating && !in_array($route_match->getRawParameter('node_type'), ['team_post', 'task_team'], TRUE)) {
      return AccessResult::allowed();
    }

    $value = $creating ? ($request?->query->all()['team_id'] ?? NULL) : $route_match->getRawParameter('arg_0');
    $teamId = self::teamId($value);
    $membersList = $route_match->getRouteName() === 'view.team_members.page_1';
    $allowed = $teamId && $this->membership->isMember($teamId, $account)
      && ($membersList || $this->membership->isAllowed($teamId, $account));

    $result = $allowed ? AccessResult::allowed() : AccessResult::forbidden();
    $result->cachePerUser()->addCacheContexts(['route']);
    if ($creating) {
      $result->addCacheContexts(['url.query_args:team_id']);
    }
    if ($teamId) {
      $result->addCacheTags(['node:' . $teamId]);
    }
    return $result;
  }

  /**
   * Accepts only positive node IDs, including values from route parameters.
   */
  public static function teamId(mixed $value): ?int {
    if (!is_int($value) && !is_string($value)) {
      return NULL;
    }
    $id = (int) $value;
    return $id > 0 && (string) $id === (string) $value ? $id : NULL;
  }

}
