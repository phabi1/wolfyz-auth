<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class LessThanOrEqualTest extends ExprTestCase
{
    public function testIncludesTheBoundary(): void
    {
        $expr = $this->db->expr()->lte('age', 30);
        self::assertSame('age <= 30', $expr->build());
        self::assertSame([1, 2], $this->ids($expr));
        self::assertSame($this->db->expr()->lt('age', 30, true)->build(), $expr->build());
    }

    public function testEscapesTheValueAndAcceptsAColumn(): void
    {
        self::assertSame('age <= "30"', $this->db->expr()->lte('age', '30')->build());
        self::assertSame('age <= id', $this->db->expr()->lte('age', $this->db->expr()->column('id'))->build());
    }
}
