<?php

namespace App\Core\Translation;

use App\Core\Di\Container;
use App\Core\Session\Session;

class LanguageFactory
{
    /**
     * The language kept in the "session" service. It is only read from an
     * already open session (a page's): an API request sending an email does
     * not start one. Setting the language opens it.
     */
    public static function create(?string $default, Container $container): Language
    {
        return new Language($default, static function (bool $start) use ($container): ?Session {
            if (!$container->has('session')) {
                return null;
            }
            if (!$start && session_status() !== PHP_SESSION_ACTIVE) {
                return null;
            }

            return $container->get('session');
        });
    }
}
