<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class LikeTest extends ExprTestCase
{
    public function testMatchesAPattern(): void
    {
        $expr = $this->db->expr()->like('name', 'Bob%');
        self::assertSame('name LIKE "Bob%"', $expr->build());
        self::assertSame([2, 4], $this->ids($expr));
    }

    public function testUnderscoreMatchesOneCharacter(): void
    {
        self::assertSame([2], $this->ids($this->db->expr()->like('name', 'B_b')));
    }

    public function testEscapesThePattern(): void
    {
        self::assertSame([3], $this->ids($this->db->expr()->like('name', "O'%")));
        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        self::assertSame('name LIKE "%\\" OR \\"1\\"=\\"1"', $this->db->expr()->like('name', '%" OR "1"="1')->build());
    }

    public function testNumbersAreMatchedAsText(): void
    {
        self::assertSame('age LIKE "2%"', $this->db->expr()->like('age', 2 . '%')->build());
        self::assertSame('age LIKE "25"', $this->db->expr()->like('age', 25)->build());
        self::assertSame([2], $this->ids($this->db->expr()->like('age', 25)));
    }
}
