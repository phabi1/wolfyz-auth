<?php

namespace App\Core\Db\Expr;

use App\Core\Db\DbAwareInterface;
use App\Core\Db\DbAwareTrait;

/**
 * field <> value, the value escaped. Like Eq, it never matches NULL (use
 * isNotNull()), and rows whose field is NULL are not selected either.
 */
class Neq implements ExprInterface, DbAwareInterface
{
    use DbAwareTrait;

    private $field;
    private $value;

    function __construct($field = null, $value = null)
    {
        $this->field = $field;
        $this->value = $value;
    }

    function build()
    {
        return $this->field . ' <> ' . $this->db->escape($this->value);
    }
}
