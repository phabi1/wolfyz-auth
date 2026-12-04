<?php

namespace App\Tests\Core\Db;

require_once __DIR__ . '/ExprTestCase.php';

use App\Core\Db\Expr;

class ExprTest extends ExprTestCase
{
    public static function factoryMethods(): array
    {
        return [
            'eq' => ['eq', ['name', 'Alice'], Expr\Eq::class],
            'neq' => ['neq', ['name', 'Alice'], Expr\Neq::class],
            'in' => ['in', ['id', [1]], Expr\In::class],
            'nin' => ['nin', ['id', [1]], Expr\NotIn::class],
            'gte' => ['gte', ['age', 1], Expr\MoreThanOrEqual::class],
            'lte' => ['lte', ['age', 1], Expr\LessThanOrEqual::class],
            'nlike' => ['nlike', ['name', 'A%'], Expr\NotLike::class],
            'and' => ['and', [[]], Expr\AndX::class],
            'or' => ['or', [[]], Expr\OrX::class],
            'gt' => ['gt', ['age', 1], Expr\MoreThan::class],
            'lt' => ['lt', ['age', 1], Expr\LessThan::class],
            'like' => ['like', ['name', 'A%'], Expr\Like::class],
            'notLike' => ['notLike', ['name', 'A%'], Expr\NotLike::class],
            'isNull' => ['isNull', ['age'], Expr\IsNull::class],
            'isNotNull' => ['isNotNull', ['age'], Expr\IsNotNull::class],
            'match' => ['match', [['name'], 'alice'], Expr\Matches::class],
            'column' => ['column', ['age'], Expr\Column::class],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('factoryMethods')]
    public function testCreatesEachExpressionType(string $method, array $args, string $class): void
    {
        self::assertInstanceOf($class, $this->db->expr()->$method(...$args));
    }

    public function testInjectsTheDatabaseIntoExpressionsThatEscapeValues(): void
    {
        // Built without a Db, Eq could not escape its value.
        self::assertSame("name = \"O\\'Hara\"", $this->db->expr()->eq('name', "O'Hara")->build());
    }

    public function testUnknownTypeThrows(): void
    {
        $this->expectExceptionMessage('Unknown expression type: between');
        $this->db->expr()->between('age', 20, 30);
    }
}
