<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class InTest extends ExprTestCase
{
    public function testMatchesAnyOfTheEscapedValues(): void
    {
        $expr = $this->db->expr()->in('name', ['Alice', "O'Hara"]);
        self::assertSame('name IN ("Alice", "O\\\'Hara") ', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }

    public function testIntegersAndArrayKeys(): void
    {
        $expr = $this->db->expr()->in('id', ['first' => 2, 'second' => 4]);
        self::assertSame('id IN (2, 4) ', $expr->build());
        self::assertSame([2, 4], $this->ids($expr));
    }

    public function testEmptyListMatchesNothing(): void
    {
        $expr = $this->db->expr()->in('id', []);
        self::assertSame('1=0', $expr->build());
        self::assertSame([], $this->ids($expr));
    }

    public function testEscapesInjectionAttempts(): void
    {
        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        $expr = $this->db->expr()->in('name', ['x") OR ("1"="1']);
        self::assertSame('name IN ("x\\") OR (\\"1\\"=\\"1") ', $expr->build());
    }

    public function testSubquery(): void
    {
        $adults = $this->db->createQuery()->select('id')->from('person')->where('age >= 30');
        $expr = $this->db->expr()->in('id', $adults);
        self::assertSame('id IN (SELECT id FROM person WHERE age >= 30) ', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }
}
