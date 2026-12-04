<?php

namespace App\Core\Db\Expr;

use App\Core\Db\DbAwareInterface;
use App\Core\Db\DbAwareTrait;

/**
 * field < value or field > value (or equal). The value is escaped; to
 * compare with another column, pass $expr->column('name') as the value.
 */
abstract class Than implements ExprInterface, DbAwareInterface
{
    use DbAwareTrait;

    protected $field;

    protected $value;

    protected $equals = false;

    public function __construct($field, $value = null, bool $equals = false)
    {
        if (is_array($field)) {
            // Former signature lt([$field, $value], $equals): its value was inserted unescaped.
            throw new \InvalidArgumentException('Use lt($field, $value, $equals) / gt($field, $value, $equals).');
        }
        $this->field = $field;
        $this->value = $value;
        $this->equals = $equals;
    }

    public function build()
    {
        $value = $this->value instanceof ExprInterface ? $this->value->build() : $this->db->escape($this->value);

        return $this->field . ' ' . $this->getOperator($this->equals) . ' ' . $value;
    }

    protected abstract function getOperator(bool $equals): string;
}
