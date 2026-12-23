<?php

declare(strict_types=1);

namespace Labdoo\Tests\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Checks the country condition built by the school dashboard.
 */
final class SchoolCountryFilterTest extends UnitTestCase {

  /**
   * Only a positive GB country selection should include legacy UK records.
   */
  public function testBritishSchools(): void {
    $stack = new RequestStack();
    $stack->push(new Request());
    $container = new ContainerBuilder();
    $container->set('request_stack', $stack);
    \Drupal::setContainer($container);
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('edoovillages');
    $query = $this->createPartialMock(Sql::class, ['addField', 'addGroupBy']);
    $field = 'node__field_country.field_country_value';
    $query->addWhere('1', $field, ['GB'], 'in');
    $query->addWhere('2', $field, ['ES'], 'in');
    $query->addWhere('2', 'node_field_data.status', '1', '=');
    $query->addWhere('3', $field, ['GB'], 'not in');
    $expected = $query->where;
    $expected[1]['conditions'][0]['value'] = ['GB', 'UK'];

    labdoo_edoovillage_views_query_alter($view, $query);
    $this->assertSame($expected, $query->where);
  }

}
