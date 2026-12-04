<?php

namespace App\Core\Db\Expr;

/** field >= value: gte($field, $value), same as gt($field, $value, true). */
class MoreThanOrEqual extends MoreThan
{
    public function __construct($field, $value = null)
    {
        parent::__construct($field, $value, true);
    }
}
