<?php

namespace App\Core\Db\Expr;

/**
 * field IS NULL. Eq cannot do it: "field = NULL" is never true in SQL.
 */
class IsNull implements ExprInterface
{
    private $field;

    function __construct($field = null)
    {
        $this->field = $field;
    }

    function build()
    {
        return $this->field . ' IS NULL';
    }
}
