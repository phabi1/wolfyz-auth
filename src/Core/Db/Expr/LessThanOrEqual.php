<?php

namespace App\Core\Db\Expr;

/** field <= value: lte($field, $value), same as lt($field, $value, true). */
class LessThanOrEqual extends LessThan
{
    public function __construct($field, $value = null)
    {
        parent::__construct($field, $value, true);
    }
}
