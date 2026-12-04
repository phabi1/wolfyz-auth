<?php

namespace App\Core\Mvc\View\Helper;

class Escape
{
    public function __invoke($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
