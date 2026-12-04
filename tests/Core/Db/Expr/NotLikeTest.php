<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class NotLikeTest extends ExprTestCase
{
    public function testExcludesAPattern(): void
    {
        $expr = $this->db->expr()->notLike('name', 'Bob%');
        self::assertSame('name NOT LIKE "Bob%"', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }

    public function testEscapesThePattern(): void
    {
        self::assertSame([1, 2, 4], $this->ids($this->db->expr()->notLike('name', "O'%")));
        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        self::assertSame('name NOT LIKE "a\\"b"', $this->db->expr()->notLike('name', 'a"b')->build());
    }
}
