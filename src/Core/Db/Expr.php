<?php

namespace App\Core\Db;

class Expr implements DbAwareInterface
{
    use DbAwareTrait;

    private $types = [
        'eq' => Expr\Eq::class,
        'neq' => Expr\Neq::class,
        'in' => Expr\In::class,
        'nin' => Expr\NotIn::class,
        'and' => Expr\AndX::class,
        'or' => Expr\OrX::class,
        'gt' => Expr\MoreThan::class,
        'gte' => Expr\MoreThanOrEqual::class,
        'lt' => Expr\LessThan::class,
        'lte' => Expr\LessThanOrEqual::class,
        'like' => Expr\Like::class,
        'notLike' => Expr\NotLike::class,
        'nlike' => Expr\NotLike::class,
        'isNull' => Expr\IsNull::class,
        'isNotNull' => Expr\IsNotNull::class,
        'match' => Expr\Matches::class,
        'column' => Expr\Column::class,
    ];

    public function __call($method, $args)
    {
        if (isset($this->types[$method])) {
            $class = $this->types[$method];
            $instance = new $class(...$args);
            if ($instance instanceof DbAwareInterface) {
                $instance->setDb($this->db);
            }
            return $instance;
        }
        throw new \Exception('Unknown expression type: ' . $method);
    }
}