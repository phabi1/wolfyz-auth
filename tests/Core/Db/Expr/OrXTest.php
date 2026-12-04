<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class OrXTest extends ExprTestCase
{
    public function testRequiresAnyPart(): void
    {
        $expr = $this->db->expr()->or([
            $this->db->expr()->eq('name', 'Alice'),
            $this->db->expr()->lt(['age', 26]),
        ]);
        self::assertSame('(name = "Alice") OR (age < 26)', $expr->build());
        self::assertSame([1, 2], $this->ids($expr));
    }

    public function testNestedAnd(): void
    {
        $expr = $this->db->expr()->or([
            $this->db->expr()->and([$this->db->expr()->like('name', 'Bob%'), $this->db->expr()->gt(['age', 0])]),
            $this->db->expr()->eq('id', 3),
        ]);
        self::assertSame('((name LIKE "Bob%") AND (age > 0)) OR (id = 3)', $expr->build());
        self::assertSame([2, 3], $this->ids($expr));
    }

    public function testAdd(): void
    {
        $expr = $this->db->expr()->or([$this->db->expr()->eq('id', 1)])->add($this->db->expr()->eq('id', 2));
        self::assertSame([1, 2], $this->ids($expr));
    }
}
