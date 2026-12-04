<?php

namespace App\Core\Mvc\View;

use App\Core\Di\Locator;

use App\Core\Mvc\View\Renderer\PhpRenderer;

class ViewFactory
{
    /**
     * @param array|null $globals variables given to every template ("view.globals"
     *                            parameter), e.g. ['lang' => 'fr']
     */
    public static function create(Locator $helpers, ?array $globals = null): View
    {
        $view = new View();
        $view->setHelpers($helpers);
        $view->setGlobals($globals ?? []);
        $view->setRenderer(new PhpRenderer());
        return $view;
    }
}