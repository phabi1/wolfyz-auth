<?php

namespace App\Tests\Core\Mvc\View;

use App\Core\Config\Parameters;
use App\Core\Di\Container;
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
        $view = $this->view(['view' => ['globals' => ['lang' => 'en']]]);

        self::assertSame(['authName' => 'Wolf Auth', 'lang' => 'en'], $view->getGlobals());
        // The layout gets them too: the mail layout's <html lang>.
        self::assertStringStartsWith('<html lang="en">', trim($view->render('mails/auth/password/reset.html', ['url' => self::RESET_URL])));
    }

    public function testWithoutGlobalsTheLayoutsDefaultToFrench(): void
    {
        $view = $this->view([]);

        self::assertSame(['authName' => 'Wolf Auth'], $view->getGlobals());
        self::assertStringStartsWith('<html lang="fr">', trim($view->render('mails/auth/password/reset.html', ['url' => self::RESET_URL])));
    }

    public function testTaggedServicesGiveGlobals(): void
    {
        // auth.name is tagged "view.global": an invokable service gives its result.
        self::assertSame('Club Auth', $this->view(['auth' => ['name' => 'Club Auth']])->getGlobals()['authName']);
        // The view.globals parameter wins over the services.
        self::assertSame('Autre nom', $this->view([
            'auth' => ['name' => 'Club Auth'],
            'view' => ['globals' => ['authName' => 'Autre nom']],
        ])->getGlobals()['authName']);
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
        $view = $this->view(['view' => ['globals' => ['lang' => 'en']]]);
        $view->setGlobals(['siteColor' => 'red']);

        self::assertSame(['siteColor' => 'red'], $view->getGlobals());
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
        $container = new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/auth.php',
            ['parameters' => ['factory' => fn () => new Parameters($parameters)]],
        ));

        return $container->get('view');
    }
}
