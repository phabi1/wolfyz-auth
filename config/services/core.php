<?php

use App\Core\Di\Locator;
return [
    'parameters' => [
        'factory' => [App\Core\Config\ParametersFactory::class, 'create'],
    ],
    'db' => [
        'factory' => [App\Core\Db\DbFactory::class, 'create'],
        'arguments' => ['@parameters'],
    ],
    'session' => [
        'factory' => [App\System\Session\SessionFactory::class, 'create'],
    ],
    'route.matcher' => [
        'class' => App\Core\Routing\RouteMatcher::class,
        'arguments' => ['@routes'],
    ],
    'route.generator' => [
        'class' => App\Core\Routing\RouteGenerator::class,
        'arguments' => ['@routes'],
    ],
    'routes' => [
        'factory' => [App\Core\Routing\RoutesFactory::class, 'create'],
        'arguments' => ['@route.loader'],
    ],
    'route.loader' => [
        'class' => App\Core\Routing\RouteLoader::class,
    ],
    'controller' => [
        'class' => App\Core\Di\Locator::class,
        'arguments' => ['controller']
    ],
    'controller.helpers' => [
        'class' => App\Core\Di\Locator::class,
        'arguments' => ['controller.helper'],
    ],
    'controller.helper.csrf_token' => [
        'class' => App\Core\Mvc\Controller\Helper\CsrfToken::class,
        'arguments' => ['@session'],
        'tags' => [['name' => 'controller.helper', 'value' => 'csrf-token']]
    ],
    'controller.helper.translator' => [
        'class' => App\Core\Mvc\Controller\Helper\Translator::class,
        'arguments' => ['@translator'],
        'tags' => [['name' => 'controller.helper', 'value' => 'translate']]
    ],
    'controller.helper.use_case_bus' => [
        'class' => App\Core\Mvc\Controller\Helper\UseCaseBus::class,
        'arguments' => ['@use-case-bus'],
        'tags' => [['name' => 'controller.helper', 'value' => 'use-case-bus']]
    ],
    'view' => [
        'factory' => [App\Core\Mvc\View\ViewFactory::class, 'create'],
        'arguments' => ['@view.helper', '!view.globals', '@view.global'],
    ],
    // Services tagged "view.global" give a variable to every view.
    'view.global' => [
        'class' => App\Core\Di\Locator::class,
        'arguments' => ['view.global'],
    ],
    'view.helper' => [
        'class' => App\Core\Di\Locator::class,
        'arguments' => ['view.helper'],
    ],
    'view.helper.layout' => [
        'class' => App\Core\Mvc\View\Helper\Layout::class,
        'tags' => [['name' => 'view.helper', 'value' => 'layout']],
    ],
    'view.helper.vite' => [
        'class' => App\Core\Mvc\View\Helper\Vite::class,
        'tags' => [['name' => 'view.helper', 'value' => 'vite']],
    ],
    'view.helper.route' => [
        'class' => App\Core\Mvc\View\Helper\Route::class,
        'arguments' => ['@route.generator'],
        'tags' => [['name' => 'view.helper', 'value' => 'route']],
    ],
    'view.helper.asset' => [
        'class' => App\Core\Mvc\View\Helper\Asset::class,
        'tags' => [['name' => 'view.helper', 'value' => 'asset']],
    ],
    'view.helper.translator' => [
        'class' => App\Core\Mvc\View\Helper\Translator::class,
        'arguments' => ['@translator'],
        'tags' => [['name' => 'view.helper', 'value' => 'translate']],
    ],
    'view.helper.escape' => [
        'class' => App\Core\Mvc\View\Helper\Escape::class,
        'tags' => [['name' => 'view.helper', 'value' => 'escape']],
    ],
    // Name shown to users: $appName in the views, OTP issuer, mail sender.
    'app.name' => [
        'class' => App\Core\AppName::class,
        'arguments' => ['!app.name'],
        'tags' => [['name' => 'view.global', 'value' => 'appName']],
    ],
    // The current language, kept in the session: $lang in the views,
    // Content-Language of the emails, translations.
    'language' => [
        'class' => \App\Core\Localization\Language::class,
        'arguments' => ['@session', '!language'],
        'tags' => [['name' => 'view.global', 'value' => 'lang']],
    ],
    'translator' => [
        'class' => App\Core\Translation\Translator::class,
        'arguments' => ['@language'],
    ],
    'use-case-bus' => [
        'class' => \App\Core\UseCase\UseCaseBus::class
    ],
    'entity.definition' => [
        'factory' => [\App\Core\Entity\EntityDefinitionFactory::class, 'create'],
    ],
    'entity.manager' => [
        'class' => \App\Core\Entity\EntityManager::class,
        'arguments' => ['@entity.definition', '@db', '@entity.repository']
    ],
    'entity.repository' => [
        'class' => \App\Core\Entity\EntityRepositoryLocator::class,
    ],
    'mailer' => [
        'class' => \App\Core\Mail\Mailer::class,
        'arguments' => ['@view', '@parameters', '@language']
    ],
    'mail.command.test' => [
        'class' => \App\Core\Mail\Command\MailTestCommand::class,
        'arguments' => ['@mailer'],
        'tags' => [['name' => 'command', 'command' => 'mail:test']],
    ],
    'helper.string' => [
        'class' => \App\Core\Helper\StringHelper::class,
    ],
    'watchdog' => [
        'class' => \App\Core\Watchdog\WatchdogService::class,
        'arguments' => ['@watchdog.storage.db', '!watchdog.levels'],
    ],
    'watchdog.storage.db' => [
        'class' => \App\Core\Watchdog\Storage\DbStorage::class,
        'arguments' => ['@db'],
    ],
];