<?php

namespace App\Core\Mvc\View;

use App\Core\Di\Locator;

class View
{
    private ?Renderer\RendererInterface $renderer = null;

    private Locator $helpers;

    /** Names the PHP renderer uses itself. */
    private const RESERVED = ['this', 'template', 'data', 'templatePath', 'content'];

    /** Variables given to every template and layout ("view.globals" parameter). */
    private array $globals = [];

    /** @var array<string, callable> global variables computed at each rendering */
    private array $providers = [];

    public function setRenderer(Renderer\RendererInterface $renderer)
    {
        $this->renderer = $renderer;
        $this->renderer->setView($this);
    }

    public function getHelpers(): Locator
    {
        return $this->helpers;
    }

    public function setHelpers(Locator $helpers)
    {
        $this->helpers = $helpers;
    }

    public function addGlobal(string $name, mixed $value): void
    {
        $this->checkName($name);
        $this->globals[$name] = $value;
    }

    /**
     * A global variable whose value is computed at each rendering, so that it
     * follows changes (e.g. the current language). A value set with
     * addGlobal()/setGlobals() under the same name wins over it.
     */
    public function addGlobalProvider(string $name, callable $provider): void
    {
        $this->checkName($name);
        $this->providers[$name] = $provider;
    }

    private function checkName(string $name): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) || in_array($name, self::RESERVED, true)) {
            throw new \InvalidArgumentException(sprintf('"%s" cannot be a view variable name.', $name));
        }
    }

    /** Replaces the global variables (not the providers). */
    public function setGlobals(array $globals): void
    {
        $this->globals = [];
        foreach ($globals as $name => $value) {
            $this->addGlobal((string) $name, $value);
        }
    }

    /** The global variables now: the providers' values, then the set ones. */
    public function getGlobals(): array
    {
        $globals = [];
        foreach ($this->providers as $name => $provider) {
            $globals[$name] = $provider();
        }

        return array_merge($globals, $this->globals);
    }

    /**
     * Renders a template, then its layout if it extends one. Both get the
     * global variables; the template's own data take precedence over them.
     */
    public function render($template, $data = [])
    {
        try {
            if ($this->renderer) {
                $globals = $this->getGlobals();
                $content = $this->renderer->render($template, array_merge($globals, $data));
                $layoutHelper = $this->getHelpers()->get('layout');
                if ($layoutHelper->hasLayout()) {
                    $layoutName = $layoutHelper->getLayout();
                    $content = $this->renderer->render('layouts/' . $layoutName, $globals);
                }
                $layoutHelper->reset();
                return $content;
            }
            return '';
        } catch (\Throwable $e) {
            return ($e->getMessage());
        }
    }

}