<?php

namespace App\Core\Db\Expr;

use App\Core\Db\DbAwareInterface;
use App\Core\Db\DbAwareTrait;
use App\Core\Db\Query;

class In implements ExprInterface, DbAwareInterface
{
    use DbAwareTrait;
    
    private $field;
    private $values;

    function __construct($field = null, $values = [])
    {
        $this->field = $field;
        $this->values = $values;
    }

    function build()
    {
        if (empty($this->values)) {
            return $this->emptyListCondition();
        }

        if ($this->values instanceof Query) {
            return $this->field . ' ' . $this->operator() . ' (' . $this->values->build() . ') ';
        } else {
            // Escape each value: Db::escape() leaves arrays untouched.
            return $this->field . ' ' . $this->operator() . ' (' . implode(', ', array_map(
                fn ($value) => $this->db->escape($value),
                array_values($this->values),
            )) . ') ';
        }
    }

    protected function operator(): string
    {
        return 'IN';
    }

    /** No value to be in: always false. */
    protected function emptyListCondition(): string
    {
        return '1=0';
    }
}
