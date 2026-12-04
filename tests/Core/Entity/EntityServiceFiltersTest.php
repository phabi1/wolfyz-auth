<?php

namespace App\Tests\Core\Entity;

require_once dirname(__DIR__) . '/Db/ExprTestCase.php';

use App\Core\Entity\EntityManager;
use App\Core\Entity\EntityService;
use App\Tests\Core\Db\ExprTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Every filter operator of EntityService::applyFilterToSql() builds a working condition. */
class EntityServiceFiltersTest extends ExprTestCase
{
    public static function filters(): array
    {
        return [
            'scalar' => ['name', 'Alice', [1]],
            'eq' => ['name', ['eq' => 'Alice'], [1]],
            'neq' => ['name', ['neq' => 'Alice'], [2, 3, 4]],
            'gt' => ['age', ['gt' => 30], [3]],
            'gte' => ['age', ['gte' => 30], [1, 3]],
            'lt' => ['age', ['lt' => 30], [2]],
            'lte' => ['age', ['lte' => 30], [1, 2]],
            'range' => ['age', ['gt' => 20, 'lte' => 30], [1, 2]],
            'in' => ['id', ['in' => [1, 3]], [1, 3]],
            'empty in is ignored' => ['id', ['in' => []], [1, 2, 3, 4]],
            'nin' => ['id', ['nin' => [1, 3]], [2, 4]],
            'like' => ['name', ['like' => 'ob'], [2, 4]],
            'nlike' => ['name', ['nlike' => 'ob'], [1, 3]],
            'with alias' => ['age', ['gte' => 40], [3], 'p'],
        ];
    }

    #[DataProvider('filters')]
    public function testFilter(string $field, mixed $condition, array $expected, ?string $alias = null): void
    {
        $entityManager = $this->createMock(EntityManager::class);
        $entityManager->method('getDb')->willReturn($this->db);
        $service = new class($entityManager) extends EntityService {
            public function filter($query, $field, $condition, $alias = null): void
            {
                $this->applyFilterToSql($query, $field, $condition, $alias);
            }
        };

        $query = $this->db->createQuery()->select($alias ? $alias . '.id' : 'id', 'id')
            ->from('person', $alias)->orderBy('id');
        $service->filter($query, $field, $condition, $alias);

        self::assertSame($expected, array_map(fn ($row) => (int) $row->id, $this->db->rows($query)));
    }
}
