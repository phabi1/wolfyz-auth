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

    public function testThePatternIsNotEscaped(): void
    {
        // Unlike Eq and In, the value is inserted as is: only pass trusted patterns.
        self::assertSame('name LIKE "a"b"', $this->db->expr()->like('name', 'a"b')->build());
    }
}
