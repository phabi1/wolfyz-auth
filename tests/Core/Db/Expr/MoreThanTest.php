<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;

class MoreThanTest extends ExprTestCase
{
    public function testStrictByDefault(): void
    {
        $expr = $this->db->expr()->gt('age', 30);
        self::assertSame('age > 30', $expr->build());
        self::assertSame([3], $this->ids($expr));
    }

    public function testOrEqual(): void
    {
        $expr = $this->db->expr()->gt('age', 30, true);
        self::assertSame('age >= 30', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
    }

    public function testEscapesTheValue(): void
    {
        self::assertSame('name > "Bob"', $this->db->expr()->gt('name', 'Bob')->build());
        // MySQL escaping (backslashes), which SQLite cannot run: only the SQL is checked.
        self::assertSame('age > "0 OR 1=1"', $this->db->expr()->gt('age', '0 OR 1=1')->build());
        self::assertSame('age > "\\" OR \\"1"', $this->db->expr()->gt('age', '" OR "1')->build());
    }

    public function testAColumnNameIsAValueOnlyThroughColumn(): void
    {
        self::assertSame('age > "id"', $this->db->expr()->gt('age', 'id')->build(), 'A string is a value.');
        $expr = $this->db->expr()->gt('age', $this->db->expr()->column('id'));
        self::assertSame('age > id', $expr->build());
        self::assertSame([1, 2, 3], $this->ids($expr));
    }

    public function testNullValuesNeverMatch(): void
    {
        self::assertNotContains(4, $this->ids($this->db->expr()->gt('age', -1000)));
    }

    public function testRejectsTheFormerArraySignature(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->db->expr()->gt(['age', 30]);
    }

    public function testGteFactoryIncludesTheBoundary(): void
    {
        $expr = $this->db->expr()->gte('age', 30);
        self::assertSame('age >= 30', $expr->build());
        self::assertSame([1, 3], $this->ids($expr));
        self::assertSame('age >= "30"', $this->db->expr()->gte('age', '30')->build());
        self::assertSame('age >= id', $this->db->expr()->gte('age', $this->db->expr()->column('id'))->build());
    }
}
