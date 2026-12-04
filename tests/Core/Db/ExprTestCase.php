<?php

namespace App\Tests\Core\Db;

use App\Core\Db\Db;
use App\Core\Db\Expr\ExprInterface;
use App\Core\Db\Handler\PdoHandler;
use PHPUnit\Framework\TestCase;

/**
 * In-memory SQLite database with a small "person" table, to check both the
 * SQL an expression builds and the rows it selects.
 */
abstract class ExprTestCase extends TestCase
{
    protected Db $db;

    protected function setUp(): void
    {
        $handler = new PdoHandler('sqlite::memory:');
        $handler->execute('CREATE TABLE person (id INTEGER PRIMARY KEY, name TEXT, age INTEGER NULL)');
        foreach ([[1, 'Alice', 30], [2, 'Bob', 25], [3, "O'Hara", 40], [4, 'Bobby', null]] as [$id, $name, $age]) {
            $handler->execute(sprintf(
                'INSERT INTO person (id, name, age) VALUES (%d, %s, %s)',
                $id,
                $handler->escape($name),
                $age === null ? 'NULL' : $age,
            ));
        }
        $this->db = new Db($handler);
    }

    /** @return int[] ids of the people the expression selects */
    protected function ids(ExprInterface $expr): array
    {
        $query = $this->db->createQuery()->select('id')->from('person')->where($expr)->orderBy('id');

        return array_map(fn ($row) => (int) $row->id, $this->db->rows($query));
    }
}
