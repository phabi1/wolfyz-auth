<?php

namespace App\Core\Mvc\View;

use App\Core\Di\Locator;

use App\Core\Mvc\View\Renderer\PhpRenderer;

class ViewFactory
{
    /**
     * @param array|null   $globals  variables given to every template ("view.globals"
     *                               parameter), e.g. ['lang' => 'fr']; they win over
     *                               the services' ones
     * @param Locator|null $services services tagged "view.global": the tag value is
     *                               the variable name, the value the service (the
     *                               result of calling it at each rendering when it
     *                               is invokable)
     */
    public static function create(Locator $helpers, ?array $globals = null, ?Locator $services = null): View
    {
        $view = new View();
        $view->setHelpers($helpers);
        foreach ($services?->keys() ?? [] as $name) {
            $service = $services->get($name);
            if (is_callable($service)) {
                $view->addGlobalProvider($name, $service);
            } else {
                $view->addGlobal($name, $service);
            }
        }
        foreach ($globals ?? [] as $name => $value) {
            $view->addGlobal((string) $name, $value);
        }
        $view->setRenderer(new PhpRenderer());
        return $view;
    }
}