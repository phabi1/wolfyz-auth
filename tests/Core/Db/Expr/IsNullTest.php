<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class IsNullTest extends ExprTestCase
{
    public function testSelectsNullValues(): void
    {
        $expr = $this->db->expr()->isNull('age');
        self::assertSame('age IS NULL', $expr->build());
        self::assertSame([4], $this->ids($expr));
    }

    public function testCombinedInAnOr(): void
    {
        // The classic "never set or lower than" condition.
        $expr = $this->db->expr()->or([$this->db->expr()->isNull('age'), $this->db->expr()->lt(['age', 26])]);
        self::assertSame('(age IS NULL) OR (age < 26)', $expr->build());
        self::assertSame([2, 4], $this->ids($expr));
    }
}
