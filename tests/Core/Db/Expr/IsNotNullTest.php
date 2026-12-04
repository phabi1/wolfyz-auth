<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class IsNotNullTest extends ExprTestCase
{
    public function testSelectsSetValues(): void
    {
        $expr = $this->db->expr()->isNotNull('age');
        self::assertSame('age IS NOT NULL', $expr->build());
        self::assertSame([1, 2, 3], $this->ids($expr));
    }
}
