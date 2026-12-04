<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Core\Db\Expr\NotLike;
use App\Tests\Core\Db\ExprTestCase;

class NotLikeTest extends ExprTestCase
{
    public function testExcludesAPattern(): void
    {
        // No factory method: built directly.
        $expr = new NotLike('name', 'Bob%');
        self::assertSame('name NOT LIKE "Bob%"', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }

    public function testThePatternIsNotEscaped(): void
    {
        self::assertSame('name NOT LIKE "a"b"', (new NotLike('name', 'a"b'))->build());
    }
}
