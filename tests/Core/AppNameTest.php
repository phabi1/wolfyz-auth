<?php

namespace App\Tests\Core;

use App\Core\AppName;
use App\Auth\Otp\OtpSecretCipher;
use App\Auth\Otp\OtpService;
use App\Core\Config\Parameters;
use App\Core\Db\Db;
use App\Core\Di\Container;
use App\Core\Session\Session;
use App\Core\Entity\EntityManager;
use App\Core\Entity\EntityRepositoryInterface;
use App\Core\Entity\Definition\Definition;
use App\Core\Mail\Mailer;
use PHPUnit\Framework\TestCase;

/** The "app.name" parameter names the server in pages, emails and authenticator apps. */
final class AppNameTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 2));
        }
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->container = $this->container(['app' => ['name' => 'Club Auth']]);
    }

    public function testDefaultsToWolfAuth(): void
    {
        self::assertSame('Club Auth', (new AppName('Club Auth'))());
        self::assertSame('Wolf Auth', (new AppName(''))());
        self::assertSame('Wolf Auth', (new AppName(null))());
        self::assertSame('Wolf Auth', $this->container([])->get('app.name')());
    }

    public function testOtpIssuerFallsBackToTheName(): void
    {
        self::assertStringContainsString('&issuer=Club%20Auth&', $this->otp('', new AppName('Club Auth'))->provisioningUri('ABCDEFGH', 'jane@example.com'));
        self::assertStringContainsString('&issuer=Club%20OTP&', $this->otp('Club OTP', new AppName('Club Auth'))->provisioningUri('ABCDEFGH', 'jane@example.com'));
        self::assertStringContainsString('&issuer=Wolf%20Auth&', $this->otp(null, null)->provisioningUri('ABCDEFGH', 'jane@example.com'));
    }

    public function testViewsUseTheName(): void
    {
        $view = $this->container->get('view');
        self::assertSame('Réinitialisez votre mot de passe Club Auth', trim($view->render('mails/auth/password/reset.subject', [])));
        $variables = ['url' => 'https://auth.example.com/auth/password/reset?token=abc'];
        self::assertStringContainsString('pour votre compte Club Auth.', $view->render('mails/auth/password/reset.html', $variables));
        self::assertStringContainsString('pour votre compte Club Auth.', $view->render('mails/auth/password/reset.text', $variables));
        $verify = ['email' => 'jane@example.com', 'url' => 'https://auth.example.com/auth/email/verify?token=abc'];
        self::assertSame('Confirmez votre adresse e-mail Club Auth', trim($view->render('mails/auth/email/verify.subject', $verify)));
        self::assertStringContainsString("jane@example.com est bien l'adresse e-mail de votre compte Club Auth.", $view->render('mails/auth/email/verify.text', $verify));
        self::assertStringContainsString("jane@example.com est bien l&#039;adresse e-mail de votre compte Club Auth.", $view->render('mails/auth/email/verify.html', $verify));
        $changed = ['email' => 'jane@example.com', 'date' => '04/12/2026', 'time' => '10:30', 'resetUrl' => 'https://auth.example.com/auth/password/forgot'];
        self::assertSame('Votre mot de passe Club Auth a été modifié', trim($view->render('mails/auth/password/changed.subject', $changed)));
        self::assertStringContainsString('Le mot de passe de votre compte Club Auth jane@example.com a été modifié le 04/12/2026 à 10:30.', $view->render('mails/auth/password/changed.text', $changed));
        self::assertStringContainsString('Le mot de passe de votre compte Club Auth jane@example.com a été modifié le 04/12/2026 à 10:30.', $view->render('mails/auth/password/changed.html', $changed));
        foreach (['mails/auth/password/reset.html' => $variables, 'mails/auth/email/verify.html' => $verify, 'mails/auth/password/changed.html' => $changed] as $mail => $mailVariables) {
            $html = $view->render($mail, $mailVariables);
            self::assertStringStartsWith('<html lang="fr">', trim($html), $mail);
            self::assertStringContainsString('alt="Club Auth"', $html, $mail);
            self::assertStringContainsString("L&#039;équipe Club Auth", $html, $mail);
            self::assertStringNotContainsString('Roller Les Loups', $html, $mail);
            self::assertStringEndsWith("L'équipe Club Auth", trim($view->render(str_replace('.html', '.text', $mail), $mailVariables)), $mail);
        }
        $emailChanged = ['formerEmail' => 'old@example.com', 'newEmail' => 'new@example.com', 'date' => '04/12/2026', 'time' => '10:30', 'contactEmail' => null];
        self::assertSame("L'adresse e-mail de votre compte Club Auth a été modifiée", trim($view->render('mails/auth/email/changed.subject', $emailChanged)));
        self::assertStringContainsString("L'adresse e-mail de votre compte Club Auth a été changée de old@example.com en new@example.com", $view->render('mails/auth/email/changed.text', $emailChanged));
        self::assertStringContainsString('L&#039;adresse e-mail de votre compte Club Auth a été changée de old@example.com en new@example.com', $view->render('mails/auth/email/changed.html', $emailChanged));
    }

    /** The auth layout names the server once; its pages only give their own title. */
    public function testAuthLayoutNamesTheServerOnce(): void
    {
        $view = $this->container->get('view');
        $pages = [
            'Se connecter' => $view->render('auth/signin', ['csrf' => 'token']),
            'S&#039;inscrire' => $view->render('auth/signup', ['csrf' => 'token']),
            'Demander la réinitialisation du mot de passe' => $view->render('auth/password-forgot', ['csrf' => 'token', 'email' => '', 'error' => null, 'message' => null]),
            'Changer mon mot de passe' => $view->render('user/profile/password', ['csrf' => 'token', 'error' => null, 'errors' => []]),
            'Bienvenue' => $view->render('auth/home', ['isLoggedIn' => true]),
        ];
        foreach ($pages as $title => $html) {
            self::assertStringContainsString('<html lang="fr">', $html);
            self::assertStringContainsString("<title>$title – Club Auth</title>", $html);
            self::assertStringContainsString('alt="Club Auth"', $html);
            self::assertStringContainsString('font-medium text-gray-600">Club Auth</p>', $html);
            self::assertStringContainsString("font-semibold\">$title</h1>", $html);
            self::assertSame(3, substr_count($html, 'Club Auth'), $title);
        }
        $pages = ['auth/home', 'auth/signin', 'auth/signup', 'auth/password-forgot', 'auth/password-reset', 'auth/signin-otp', 'auth/signin-password', 'auth/email-verified',
            'user/profile/index', 'user/profile/edit', 'user/profile/password', 'user/profile/otp'];
        foreach ($pages as $page) {
            $source = file_get_contents(APP_DIR . "/views/$page.php");
            self::assertStringContainsString("extend('auth')", $source, $page);
            self::assertStringNotContainsString('appName', $source, $page);
            self::assertStringNotContainsString('<h1', $source, $page);
        }
    }

    public function testMailSenderNameDefaultsToTheName(): void
    {
        self::assertSame('Club Auth', $this->senderName(['app' => ['name' => 'Club Auth'], 'mail' => ['from' => ['email' => 'no-reply@example.com', 'name' => '']]]));
        self::assertSame('Le club', $this->senderName(['app' => ['name' => 'Club Auth'], 'mail' => ['from' => ['email' => 'no-reply@example.com', 'name' => 'Le club']]]));
    }

    private function container(array $parameters): Container
    {
        return new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/user.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'parameters' => ['factory' => fn () => new Parameters($parameters)],
                'session' => ['factory' => fn () => $this->createMock(Session::class)],
            ],
        ));
    }

    private function otp(?string $issuer, ?AppName $name): OtpService
    {
        $definition = $this->createMock(Definition::class);
        $definition->method('getTable')->willReturn('auth_user_token');
        $repository = $this->createMock(EntityRepositoryInterface::class);
        $repository->method('getDefinition')->willReturn($definition);
        $entities = $this->createMock(EntityManager::class);
        $entities->method('getRepository')->willReturn($repository);
        $entities->method('getDb')->willReturn($this->createMock(Db::class));

        return new OtpService($entities, new OtpSecretCipher(new Parameters(['auth' => ['oidc' => ['encryption_key' => 'test-key']]])), $issuer, null, $name);
    }

    private function senderName(array $parameters): string
    {
        $mailer = new Mailer($this->container->get('view'), new Parameters($parameters));

        return (new \ReflectionProperty(Mailer::class, 'from'))->getValue($mailer)['name'];
    }
}
