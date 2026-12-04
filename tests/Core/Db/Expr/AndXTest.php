<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Core\Db\Expr\AndX;
use App\Tests\Core\Db\ExprTestCase;

class AndXTest extends ExprTestCase
{
    public function testRequiresEveryPartEachWrappedInParentheses(): void
    {
        $expr = $this->db->expr()->and([
            $this->db->expr()->like('name', 'Bob%'),
            $this->db->expr()->eq('age', 25),
        ]);
        self::assertSame('(name LIKE "Bob%") AND (age = 25)', $expr->build());
        self::assertSame([2], $this->ids($expr));
    }

    public function testAddIsFluentAndAppendsAPart(): void
    {
        $expr = $this->db->expr()->and([$this->db->expr()->like('name', 'Bob%')]);
        self::assertSame($expr, $expr->add($this->db->expr()->eq('id', 4)));
        self::assertCount(2, $expr->getParts());
        self::assertSame([4], $this->ids($expr));
    }

    public function testParenthesesKeepANestedOrTogether(): void
    {
        // Without the parentheses, "age = 25 AND id = 1 OR id = 3" would select 3 alone.
        $expr = $this->db->expr()->and([
            $this->db->expr()->gt(['age', 20]),
            $this->db->expr()->or([$this->db->expr()->eq('id', 1), $this->db->expr()->eq('id', 3)]),
        ]);
        self::assertSame('(age > 20) AND ((id = 1) OR (id = 3))', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }

    public function testSinglePartAndEmptyComposite(): void
    {
        self::assertSame('(id = 1)', $this->db->expr()->and([$this->db->expr()->eq('id', 1)])->build());
        // An empty composite builds nothing: callers must not use it as a whole WHERE clause.
        self::assertSame('', (new AndX())->build());
    }

    public function testRejectsPartsThatAreNotExpressions(): void
    {
        $this->expectException(\TypeError::class);
        $this->db->expr()->and(['id = 1']);
    }
}
