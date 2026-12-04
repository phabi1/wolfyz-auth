<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class MoreThanTest extends ExprTestCase
{
    public function testStrictByDefault(): void
    {
        $expr = $this->db->expr()->gt(['age', 30]);
        self::assertSame('age > 30', $expr->build());
        self::assertSame([3], $this->ids($expr));
    }

    public function testOrEqual(): void
    {
        $expr = $this->db->expr()->gt(['age', 30], true);
        self::assertSame('age >= 30', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }

    public function testComparesTwoColumns(): void
    {
        $expr = $this->db->expr()->gt(['age', 'id']);
        self::assertSame('age > id', $expr->build());
        self::assertSame([1, 2, 3], $this->ids($expr));
    }
}
