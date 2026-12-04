<?php

namespace App\Core\Db;

use App\Core\Db\Exception\DuplicateEntryException;
use App\Core\Db\Exception\DbException;
use App\Core\Db\Expr\ExprInterface;

class Db
{
    private $_handler;

    private $_expr;

    public function __construct($handler)
    {
        $this->_handler = $handler;
    }

    public function getHandler()
    {
        return $this->_handler;
    }

    public function createQuery()
    {
        return new Query($this->_handler);
    }

    public function expr()
    {
        if (!$this->_expr) {
            $this->_expr = new Expr();
            $this->_expr->setDb($this);
        }
        return $this->_expr;
    }

    public function escape(mixed $value): mixed
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            // Returned as is, false would build "field = " (invalid SQL).
            return $value ? 1 : 0;
        }
        if (is_string($value)) {
            return $this->_handler->escape($value);
        }
        return $value;
    }

    public function quote(string $field): string
    {
        return '`' . $field . '`';
    }

    public function beginTransaction()
    {
        $this->_handler->execute('START TRANSACTION');
    }

    public function commit()
    {
        $this->_handler->execute('COMMIT');
    }

    public function rollback()
    {
        $this->_handler->execute('ROLLBACK');
    }

    public function rows($sql)
    {
        if ($sql instanceof Query) {
            $sql = $sql->build();
        }
        $res = $this->_handler->fetchAll($sql);
        return $res;
    }

    public function row($sql)
    {
        if ($sql instanceof Query) {
            $sql = $sql->build();
        }
        $res = $this->_handler->fetchRow($sql);
        return $res;
    }

    public function value($sql)
    {
        if ($sql instanceof Query) {
            $sql = $sql->build();
        }
        $res = $this->_handler->fetchValue($sql);
        return $res;
    }

    public function insert($table, $data)
    {
        $keys = array_map(function ($field) {
            return $this->quote($field);
        }, array_keys($data));

        $values = array_map(function ($value) {
            return $this->escape($value);
        }, array_values($data));

        $sql = 'INSERT INTO ' . $this->quote($this->_handler->prefix . $table) . '(' . implode(',', $keys) . ') VALUES (' . implode(',', $values) . ')';

        try {
            $this->_handler->execute($sql);
        } catch (\Exception $e) {
            $this->handleError($e);
        }
        return $this->_handler->insertId();
    }

    public function update($table, $data, string|ExprInterface $where)
    {
        $keys = array_map(function ($field) {
            return $this->quote($field);
        }, array_keys($data));
        $values = array_map(function ($value) {
            return $this->escape($value);
        }, array_values($data));



        $sql = 'UPDATE ' . $this->quote($this->_handler->prefix . $table) . ' SET ';
        $sets = [];
        foreach ($keys as $i => $key) {
            $sets[] = $key . '=' . $values[$i];
        }
        $sql .= implode(',', $sets);

        if ($where) {
            if ($where instanceof ExprInterface) {
                $sql .= ' WHERE ' . $where->build();
            } elseif (is_string($where) && $where !== '') {
                $sql .= ' WHERE ' . $where;
            }
        }

        try {
            $res = $this->_handler->execute($sql);
            return $res;
        } catch (\Exception $e) {
            $this->handleError($e);
        }
    }

    public function delete($table, string|ExprInterface $where)
    {
        $sql = 'DELETE FROM ' . $this->quote($this->_handler->prefix . $table);
        if ($where) {
            if ($where instanceof ExprInterface) {
                $sql .= ' WHERE ' . $where->build();
            } elseif (is_string($where) && $where !== '') {
                $sql .= ' WHERE ' . $where;
            }
        }

        try {
            $res = $this->_handler->execute($sql);
            return $res;
        } catch (\Exception $e) {
            $this->handleError($e);
        }
    }

    private function handleError($e)
    {
        $error = $this->_handler->lastError();
        $message = $error[2] ?? null;
        if (!$message) {
            $message = 'Unknown database error.';
        }
        if (str_contains($message, 'Duplicate entry')) {
            throw new DuplicateEntryException($message, $this->_handler->lastQuery());
        }
        throw new DbException($message, $this->_handler->lastQuery());
    }

}