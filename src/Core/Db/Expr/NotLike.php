<?php

namespace App\Core\Db\Expr;

use App\Core\Db\DbAwareInterface;
use App\Core\Db\DbAwareTrait;

/**
 * field NOT LIKE pattern. The pattern is escaped as a string literal; its % and _
 * wildcards keep their meaning (escape them to match them literally).
 */
class NotLike implements ExprInterface, DbAwareInterface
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
        return $this->field . ' NOT LIKE ' . $this->db->escape((string) $this->value);
    }
}
