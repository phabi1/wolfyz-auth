<?php

namespace App\Core\Db\Expr;

/**
 * field IS NOT NULL. Eq cannot do it: "field = NULL" is never true in SQL.
 */
class IsNotNull implements ExprInterface
{
    private $field;

    function __construct($field = null)
    {
        $this->field = $field;
    }

    function build()
    {
        return $this->field . ' IS NOT NULL';
    }
}
