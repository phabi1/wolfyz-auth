<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

/** MATCH ... AGAINST is MySQL full-text search: only the built SQL is checked. */
class MatchesTest extends ExprTestCase
{
    public function testBuildsABooleanModeFullTextSearch(): void
    {
        $expr = $this->db->expr()->match(['name', 'email'], 'alice*');
        self::assertSame('MATCH(name, email) AGAINST ("alice*" IN BOOLEAN MODE)', $expr->build());
    }

    public function testEscapesTheSearchedText(): void
    {
        $expr = $this->db->expr()->match(['name'], '") OR ("1');
        self::assertSame('MATCH(name) AGAINST ("\\") OR (\\"1" IN BOOLEAN MODE)', $expr->build());
    }
}
