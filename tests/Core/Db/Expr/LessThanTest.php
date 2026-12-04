<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class LessThanTest extends ExprTestCase
{
    public function testStrictByDefault(): void
    {
        $expr = $this->db->expr()->lt(['age', 30]);
        self::assertSame('age < 30', $expr->build());
        self::assertSame([2], $this->ids($expr));
    }

    public function testOrEqual(): void
    {
        $expr = $this->db->expr()->lt(['age', 30], true);
        self::assertSame('age <= 30', $expr->build());
        self::assertSame([1, 2], $this->ids($expr));
    }

    public function testNullValuesNeverMatch(): void
    {
        self::assertNotContains(4, $this->ids($this->db->expr()->lt(['age', 1000])));
    }

    public function testBothSidesAreRawSql(): void
    {
        // Columns, functions or numbers: nothing is escaped, so never pass user input.
        $expr = $this->db->expr()->lt(['COALESCE(age, -1)', 0]);
        self::assertSame('COALESCE(age, -1) < 0', $expr->build());
        self::assertSame([4], $this->ids($expr));
        self::assertSame('a < b', $this->db->expr()->lt(['a', 'b'])->build());
    }
}
