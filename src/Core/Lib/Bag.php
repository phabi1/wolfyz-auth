<?php

namespace App\Core\Lib;

class Bag
{
    private array $items = [];

    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    public function set(string|int $key, $value): void
    {
        $this->items[$key] = $value;
    }

    public function get(string|int $key)
    {
        return $this->items[$key] ?? null;
    }

    public function has(string|int $key): bool
    {
        return array_key_exists($key, $this->items);
    }

    public function remove(string|int $key): void
    {
        unset($this->items[$key]);
    }

    public function clear(): void
    {
        $this->items = [];
    }

    public function all(): array
    {
        return $this->items;
    }
}