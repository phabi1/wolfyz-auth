<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class NeqTest extends ExprTestCase
{
    public function testExcludesAnEscapedValue(): void
    {
        $expr = $this->db->expr()->neq('name', 'Alice');
        self::assertSame('name <> "Alice"', $expr->build());
        self::assertSame([2, 3, 4], $this->ids($expr));
        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        self::assertSame('name <> "\\" OR \\"1"', $this->db->expr()->neq('name', '" OR "1')->build());
    }

    public function testNumbersBooleansAndNull(): void
    {
        self::assertSame('age <> 25', $this->db->expr()->neq('age', 25)->build());
        self::assertSame('flag <> 0', $this->db->expr()->neq('flag', false)->build());
        // Rows whose field is NULL are not "different": NULL <> 25 is not true.
        self::assertSame([1, 3], $this->ids($this->db->expr()->neq('age', 25)));
        self::assertSame([], $this->ids($this->db->expr()->neq('age', null)), 'Use isNotNull().');
    }
}
