<?php

namespace App\Tests\Core\Mvc\View;

use App\Core\Config\Parameters;
use App\Core\Di\Container;
use App\Core\Session\Session;
use App\Core\Mvc\View\View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Global view variables ("view.globals"): given to every template and layout. */
final class ViewGlobalsTest extends TestCase
{
    private const RESET_URL = 'https://auth.example.com/auth/password/reset?token=abc';

    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 4));
        }
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
    }

    public function testGlobalsComeFromTheParameters(): void
    {
        $view = $this->view(['view' => ['globals' => ['siteColor' => 'red', 'lang' => 'en']]]);

        // The parameter wins over the services (here the language's "lang").
        self::assertSame(['appName' => 'Wolf Auth', 'lang' => 'en', 'impersonation' => null, 'siteColor' => 'red'], $view->getGlobals());
        // The layout gets them too: the mail layout's <html lang>.
        self::assertStringStartsWith('<html lang="en">', trim($view->render('mails/auth/password/reset.html', ['url' => self::RESET_URL])));
    }

    public function testWithoutGlobalsTheLayoutsDefaultToFrench(): void
    {
        $view = $this->view([]);

        self::assertSame(['appName' => 'Wolf Auth', 'lang' => 'fr', 'impersonation' => null], $view->getGlobals());
        self::assertStringStartsWith('<html lang="fr">', trim($view->render('mails/auth/password/reset.html', ['url' => self::RESET_URL])));
    }

    public function testTheLangFollowsTheCurrentLanguage(): void
    {
        $container = $this->container(['language' => 'en']);
        $view = $container->get('view');
        $render = fn (): string => trim($view->render('mails/auth/password/reset.html', ['url' => self::RESET_URL]));

        self::assertStringStartsWith('<html lang="en">', $render());
        // Read at each rendering: changing the language after the view is built counts.
        $container->get('language')->set('de');
        self::assertStringStartsWith('<html lang="de">', $render());
        self::assertSame('de', $view->getGlobals()['lang']);
    }

    public function testProvidersAreCheckedLikeGlobals(): void
    {
        $view = $this->view([]);
        $view->addGlobalProvider('counter', fn (): int => 42);
        self::assertSame(42, $view->getGlobals()['counter']);

        $this->expectException(\InvalidArgumentException::class);
        $view->addGlobalProvider('templatePath', fn (): string => '/etc/passwd');
    }

    public function testTaggedServicesGiveGlobals(): void
    {
        // app.name is tagged "view.global": an invokable service gives its result.
        self::assertSame('Club Auth', $this->view(['app' => ['name' => 'Club Auth']])->getGlobals()['appName']);
        // The view.globals parameter wins over the services.
        self::assertSame('Autre nom', $this->view([
            'app' => ['name' => 'Club Auth'],
            'view' => ['globals' => ['appName' => 'Autre nom']],
        ])->getGlobals()['appName']);
    }

    public function testTheTemplateDataTakePrecedence(): void
    {
        $view = $this->view([]);
        $view->addGlobal('url', 'https://global.example/');

        self::assertStringContainsString(self::RESET_URL, $view->render('mails/auth/password/reset.text', ['url' => self::RESET_URL]));
        self::assertStringContainsString('https://global.example/', $view->render('mails/auth/password/reset.text'));
    }

    public function testSetGlobalsReplacesThem(): void
    {
        $view = $this->view(['view' => ['globals' => ['siteColor' => 'red']]]);
        $view->setGlobals(['siteColor' => 'blue']);

        // The services' globals stay.
        self::assertSame(['appName' => 'Wolf Auth', 'lang' => 'fr', 'impersonation' => null, 'siteColor' => 'blue'], $view->getGlobals());
    }

    public static function invalidNames(): array
    {
        return [['this'], ['template'], ['data'], ['templatePath'], ['content'], ['1lang'], ['site-name'], ['']];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsNamesThatAreNotUsableVariables(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->view([])->addGlobal($name, 'value');
    }

    private function view(array $parameters): View
    {
        return $this->container($parameters)->get('view');
    }

    private function container(array $parameters): Container
    {
        return new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'parameters' => ['factory' => fn () => new Parameters($parameters)],
                'session' => ['factory' => fn () => $this->session()],
            ],
        ));
    }

    /** A session keeping its values in memory. */
    private function session(): Session
    {
        $values = [];
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(function (string $key, $default = null) use (&$values) {
            return $values[$key] ?? $default;
        });
        $session->method('set')->willReturnCallback(function (string $key, $value) use (&$values): void {
            $values[$key] = $value;
        });

        return $session;
    }
}
