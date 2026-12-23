<?php

declare(strict_types=1);

namespace Drupal\labdoo_statistics\Controller;

use CommerceGuys\Addressing\Country\CountryRepositoryInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\labdoo_common\Service\Repository\CommonRepository;
use Drupal\labdoo_statistics\Constants;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists all countries in the impact counter, including those without schools.
 */
final class CountriesController extends ControllerBase {

  /**
   * Constructs the countries controller.
   */
  public function __construct(
    private readonly CommonRepository $repository,
    private readonly CountryRepositoryInterface $countries,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('labdoo_common.repository.common'),
      $container->get('address.country_repository'),
    );
  }

  /**
   * Builds the localized school directory.
   */
  public function build(): array {
    $counts = $this->repository->getSchoolCountsByCountry();
    $names = $this->countries->getList();
    $names['XX'] = (string) $this->t('Unknown country');
    $rows = [];
    foreach ($this->repository->getActiveCountries() as $code) {
      $count = $counts[$code] ?? 0;
      $rows[] = [
        'code' => $code,
        'name' => $names[$code] ?? $code,
        'flag' => isset($names[$code]) && $code !== 'XX' ? strtolower($code) : NULL,
        'count' => $count,
        'url' => $count ? Url::fromRoute('view.edoovillages.page_1', [], [
          'query' => [
            'combine' => '',
            'related_entity_autocomplete' => '',
            'field_country_value' => $code,
          ],
        ]) : NULL,
      ];
    }
    $collator = new \Collator($this->languageManager()->getCurrentLanguage()->getId());
    usort($rows, static fn(array $a, array $b): int =>
      $b['count'] <=> $a['count'] ?: $collator->compare($a['name'], $b['name']) ?: $a['code'] <=> $b['code']
    );

    return [
      '#theme' => 'labdoo_school_countries',
      '#countries' => $rows,
      '#attached' => ['library' => ['labdoo_statistics/school_countries']],
      '#cache' => [
        'keys' => ['labdoo_statistics', 'school_countries'],
        'contexts' => [
          'languages:language_interface',
          'languages:language_url',
          'user.permissions',
          'user.node_grants:view',
        ],
        'tags' => array_merge(Constants::CACHE_TAGS, ['node_list', 'countries']),
      ],
    ];
  }

}
