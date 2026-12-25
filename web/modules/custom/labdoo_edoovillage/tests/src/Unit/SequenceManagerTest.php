<?php

namespace Drupal\Tests\labdoo_edoovillage\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\StatementInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Site\Settings;
use Drupal\Tests\UnitTestCase;
use Drupal\labdoo_edoovillage\Service\SequenceManager;

/**
 * Tests allocation of educational-project identifiers.
 */
#[CoversClass(SequenceManager::class)]
#[Group('labdoo_edoovillage')]
class SequenceManagerTest extends UnitTestCase {

  /**
   * Allocates above the highest title number and respects the site minimum.
   */
  #[DataProvider('titleIdsProvider')]
  public function testNextId(array $titles, int $expectedId, ?int $minimum = NULL): void {
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->expects($this->once())
      ->method('acquire')
      ->willReturn(TRUE);
    $lock->expects($this->once())
      ->method('release')
      ->with('labdoo.edoovillage.id');

    $statement = $this->createMock(StatementInterface::class);
    $statement->method('fetchField')
      ->willReturnOnConsecutiveCalls(...array_merge(array_values($titles), [FALSE]));

    $query = $this->createMock(SelectInterface::class);
    $query->method('fields')->willReturnSelf();
    $conditions = [];
    $query->method('condition')->willReturnCallback(
      static function ($field, $value) use (&$conditions, $query) {
        $conditions[$field] = $value;
        return $query;
      }
    );
    $query->expects($this->once())
      ->method('innerJoin')
      ->with('node', 'base', 'base.nid = n.nid')
      ->willReturn('base');
    $query->method('execute')->willReturn($statement);

    $database = $this->createMock(Connection::class);
    $database->expects($this->once())
      ->method('select')
      ->with('node_field_data', 'n')
      ->willReturn($query);

    $settings = new Settings($minimum === NULL ? [] : [
      'labdoo_edoovillage_sequence_min_next' => $minimum,
    ]);
    $manager = new SequenceManager($lock, $database, $settings);

    try {
      $this->assertSame($expectedId, $manager->get());
      $this->assertSame('edoovillage', $conditions['n.type']);
      $this->assertSame(1, $conditions['n.default_langcode']);
    }
    finally {
      $manager->commit();
      // Settings is a singleton. Do not leak a minimum to other tests.
      new Settings([]);
    }
  }

  /**
   * Releases the acquired lock if the query fails.
   */
  public function testQueryFailureReleasesLock(): void {
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(TRUE);
    $lock->expects($this->once())
      ->method('release')
      ->with('labdoo.edoovillage.id');
    $database = $this->createMock(Connection::class);
    $database->method('select')->willThrowException(new \RuntimeException('Query failed'));
    $manager = new SequenceManager($lock, $database, new Settings([]));

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Query failed');
    $manager->get();
  }

  /**
   * Provides existing title IDs and the next ID expected to be allocated.
   */
  public static function titleIdsProvider(): array {
    $migrationGap = [
      'Edoovillage #3178 - A',
      'Edoovillage #3285 - B',
      'Edoovillage #3286 - C',
      'Edoovillage #3287 - D',
    ];

    return [
      'migration gap' => [$migrationGap, 3288],
      'minimum above v3 maximum' => [$migrationGap, 3299, 3299],
      'minimum below next number' => [$migrationGap, 3288, 3200],
      'zero disables minimum' => [$migrationGap, 3288, 0],
      'empty sequence with minimum' => [[], 3299, 3299],
      'unordered and duplicate numbers' => [
        ['Edoovillage #9', 'Edoovillage #012: A', 'Edoovillage #2 - B', 'Edoovillage #12'],
        13,
      ],
      'ignore unrelated numbers' => [
        ['Edoovillage #7 - School #9000', 'Edoovillage #unknown - School #8000'],
        8,
      ],
      'empty sequence' => [[], 1],
      'gap after first ID' => [['Edoovillage #1 - A', 'Edoovillage #3 - C'], 4],
      'legacy starting number' => [['Edoovillage #983 - A', 'Edoovillage #984 - B'], 985],
      'deleted clone gap' => [['Edoovillage #3174 - A', 'Edoovillage #3176 - B', 'Edoovillage #3177 - C'], 3178],
      'append to complete sequence' => [['Edoovillage #1 - A', 'Edoovillage #2 - B', 'Edoovillage #3 - C'], 4],
    ];
  }

}
