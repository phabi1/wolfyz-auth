<?php

namespace App\Core\Db;

class Expr implements DbAwareInterface
{
    use DbAwareTrait;

    /** method => class, or [class, named constructor arguments it always gets] */
    private $types = [
        'eq' => Expr\Eq::class,
        'neq' => Expr\Neq::class,
        'in' => Expr\In::class,
        'nin' => Expr\NotIn::class,
        'and' => Expr\AndX::class,
        'or' => Expr\OrX::class,
        'gt' => Expr\MoreThan::class,
        'gte' => [Expr\MoreThan::class, ['equals' => true]],
        'lt' => Expr\LessThan::class,
        'lte' => [Expr\LessThan::class, ['equals' => true]],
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
            [$class, $preset] = is_array($this->types[$method]) ? $this->types[$method] : [$this->types[$method], []];
            $instance = new $class(...$args, ...$preset);
            if ($instance instanceof DbAwareInterface) {
                $instance->setDb($this->db);
            }
            return $instance;
        }
        throw new \Exception('Unknown expression type: ' . $method);
    }
}