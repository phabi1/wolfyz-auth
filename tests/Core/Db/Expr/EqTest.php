<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class EqTest extends ExprTestCase
{
    public function testComparesAFieldWithAnEscapedString(): void
    {
        $expr = $this->db->expr()->eq('name', 'Alice');
        self::assertSame('name = "Alice"', $expr->build());
        self::assertSame([1], $this->ids($expr));
    }

    public function testEscapesQuotesAndBackslashes(): void
    {
        $expr = $this->db->expr()->eq('name', "O'Hara");
        self::assertSame([3], $this->ids($expr));

        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        $injection = $this->db->expr()->eq('name', '" OR "1"="1');
        self::assertSame('name = "\\" OR \\"1\\"=\\"1"', $injection->build());
    }

    public function testLeavesNumbersUnquotedAndConvertsBooleans(): void
    {
        self::assertSame('age = 25', $this->db->expr()->eq('age', 25)->build());
        self::assertSame([2], $this->ids($this->db->expr()->eq('age', 25)));
        self::assertSame('flag = 1', $this->db->expr()->eq('flag', true)->build());
        self::assertSame('flag = 0', $this->db->expr()->eq('flag', false)->build());
        self::assertSame([], $this->ids($this->db->expr()->eq('age', false)));
    }

    public function testNullBuildsAnEqualityThatNeverMatches(): void
    {
        // SQL "= NULL" is never true: Eq cannot select NULL values (no IS NULL expression).
        $expr = $this->db->expr()->eq('age', null);
        self::assertSame('age = NULL', $expr->build());
        self::assertSame([], $this->ids($expr));
    }
}
