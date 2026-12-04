<?php

namespace App\Tests\Core\Db\Expr;

require_once dirname(__DIR__) . '/ExprTestCase.php';

use App\Tests\Core\Db\ExprTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ColumnTest extends ExprTestCase
{
    public function testBuildsTheColumnName(): void
    {
        self::assertSame('age', $this->db->expr()->column('age')->build());
        self::assertSame('person.age', $this->db->expr()->column('person.age')->build());
        self::assertSame('_private_2', $this->db->expr()->column('_private_2')->build());
    }

    public function testComparesTwoColumnsOfTheSameRow(): void
    {
        $expr = $this->db->expr()->gt('age', $this->db->expr()->column('person.id'));
        self::assertSame([1, 2, 3], $this->ids($expr));
    }

    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'starts with a digit' => ['1age'],
            'space' => ['age '],
            'SQL' => ['id OR 1=1'],
            'function' => ['COALESCE(age, 0)'],
            'quote' => ['a"b'],
            'three parts' => ['db.person.age'],
            'trailing dot' => ['person.'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsAnythingButAnIdentifier(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->db->expr()->column($name);
    }
}
