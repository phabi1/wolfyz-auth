<?php

namespace App\Core\Db\Expr;

/**
 * A column name used as a value, e.g. to compare two columns:
 * $expr->gt('age', $expr->column('min_age')). Only plain identifiers
 * ("name" or "table.name") are accepted, so it cannot carry SQL.
 */
class Column implements ExprInterface
{
    private const IDENTIFIER = '/\A[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?\z/';

    private string $name;

    public function __construct(string $name)
    {
        if (!preg_match(self::IDENTIFIER, $name)) {
            throw new \InvalidArgumentException(sprintf('Invalid column name "%s".', $name));
        }
        $this->name = $name;
    }

    public function build()
    {
        return $this->name;
    }
}
