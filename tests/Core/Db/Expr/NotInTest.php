<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class NotInTest extends ExprTestCase
{
    public function testExcludesTheEscapedValues(): void
    {
        $expr = $this->db->expr()->nin('name', ['Alice', 'Bob']);
        self::assertSame('name NOT IN ("Alice", "Bob") ', $expr->build());
        self::assertSame([3, 4], $this->ids($expr));
        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        self::assertSame('name NOT IN ("x\\") OR (\\"1") ', $this->db->expr()->nin('name', ['x") OR ("1'])->build());
    }

    public function testEmptyListExcludesNothing(): void
    {
        $expr = $this->db->expr()->nin('id', []);
        self::assertSame('1=1', $expr->build());
        self::assertSame([1, 2, 3, 4], $this->ids($expr));
    }

    public function testNullFieldsAreNotSelected(): void
    {
        self::assertSame([1, 3], $this->ids($this->db->expr()->nin('age', [25])));
    }

    public function testSubquery(): void
    {
        $adults = $this->db->createQuery()->select('id')->from('person')->where('age >= 30');
        $expr = $this->db->expr()->nin('id', $adults);
        self::assertSame('id NOT IN (SELECT id FROM person WHERE age >= 30) ', $expr->build());
        self::assertSame([2, 4], $this->ids($expr));
    }
}
