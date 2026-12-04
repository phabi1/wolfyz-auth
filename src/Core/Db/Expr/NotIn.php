<?php

namespace App\Core\Db\Expr;

/**
 * field NOT IN (values or subquery), the values escaped. Rows whose field
 * is NULL are never selected.
 */
class NotIn extends In
{
    protected function operator(): string
    {
        return 'NOT IN';
    }

    /** Not in an empty list: always true. */
    protected function emptyListCondition(): string
    {
        return '1=1';
    }
}
