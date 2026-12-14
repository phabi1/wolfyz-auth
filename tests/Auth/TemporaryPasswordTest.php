<?php

namespace App\Tests\Auth;

require_once __DIR__ . '/../User/UserTestCase.php';

use App\Auth\Controller\SignController;
use App\Auth\Otp\OtpSecretCipher;
use App\Auth\Otp\Totp;
use App\Auth\Password\PasswordResetService;
use App\Auth\Session\AuthBag;
use App\Core\Config\Parameters;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\Tests\User\UserTestCase;
use App\User\Password\PasswordEncoder;

/**
 * A user signing in with a temporary password chooses their own before
 * getting in.
 */
class TemporaryPasswordTest extends UserTestCase
{
    private array $authData = [];
    private array $sessionData = [];
    private array $globals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->globals = [$_SERVER, $_GET, $_POST];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/signin'];
        $_GET = $_POST = [];
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->db->getHandler()->execute('CREATE TABLE auth_user_otp (
            user_id TEXT PRIMARY KEY, secret TEXT NOT NULL, enabled_at DATETIME NOT NULL,
            last_step INTEGER NULL, failed_attempts INTEGER NOT NULL DEFAULT 0, locked_until DATETIME NULL
        )');
        $this->container->get('user.admin')->create([
            'email' => 'jane@example.com', 'firstname' => 'Jane', 'lastname' => 'Doe',
            'password' => 'temporary-pass', 'password_temporary' => true,
        ]);
        $this->sessionData['pending_authorize'] = '/authorize?client_id=club';
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = $this->globals;
    }

    protected function services(): array
    {
        $cipher = new OtpSecretCipher(new Parameters(['auth' => ['oidc' => ['encryption_key' => 'test-key']]]));

        return ['auth.otp.cipher' => ['factory' => fn () => $cipher]];
    }

    protected function session(): Session
    {
        $authBag = new AuthBag();
        $authBag->initialize($this->authData);
        $session = $this->createMock(Session::class);
        $session->method('getBag')->willReturn($authBag);
        $session->method('get')->willReturnCallback(fn ($key, $default = null) => $this->sessionData[$key] ?? $default);
        $session->method('has')->willReturnCallback(fn ($key) => isset($this->sessionData[$key]));
        $session->method('set')->willReturnCallback(function ($key, $value): void {
            $this->sessionData[$key] = $value;
        });
        $session->method('remove')->willReturnCallback(function ($key): void {
            unset($this->sessionData[$key]);
        });

        return $session;
    }

    public function testTheTemporaryPasswordLeadsToThePasswordChoiceBeforeSigningIn(): void
    {
        $response = $this->signIn('temporary-pass');

        self::assertSame('/signin/password', $response->headers->get('Location'));
        self::assertArrayNotHasKey('user_id', $this->authData);

        $response = $this->choosePassword(['password' => 'my-own-password', 'password_confirmation' => 'my-own-password']);

        self::assertSame('/authorize?client_id=club', $response->headers->get('Location'));
        self::assertSame($this->userId(), $this->authData['user_id']);
        self::assertSame('0', (string) $this->db->value('SELECT password_temporary FROM auth_user'));
        $hash = $this->db->value('SELECT password_hash FROM auth_user');
        self::assertTrue((new PasswordEncoder())->verify('my-own-password', $hash));
        self::assertArrayNotHasKey('password_change_pending', $this->sessionData);
        // Next sign-in: straight in with the new password.
        $this->container->get('auth.authentication')->logout();
        self::assertSame('/', $this->signIn('my-own-password')->headers->get('Location'));
        self::assertSame($this->userId(), $this->authData['user_id']);
    }

    public function testTheNewPasswordIsValidated(): void
    {
        $this->signIn('temporary-pass');

        $cases = [
            [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            [['password' => 'my-own-password', 'password_confirmation' => 'other-password'], 'password_confirmation'],
            [['password' => 'temporary-pass', 'password_confirmation' => 'temporary-pass'], 'password'],
        ];
        foreach ($cases as [$fields, $field]) {
            $response = $this->choosePassword($fields);
            self::assertSame(400, $this->statusOf($response), $field);
            self::assertStringContainsString('id="' . $field . '-error"', $this->body($response));
        }
        $response = $this->choosePassword(['password' => 'my-own-password', 'password_confirmation' => 'my-own-password', 'csrf' => 'forged']);
        self::assertSame(403, $this->statusOf($response));

        self::assertArrayNotHasKey('user_id', $this->authData);
        self::assertSame('1', (string) $this->db->value('SELECT password_temporary FROM auth_user'));
    }

    public function testThePasswordPageNeedsTheTemporaryPasswordFirst(): void
    {
        $response = $this->controller()->passwordAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));

        $this->signIn('temporary-pass');
        $this->sessionData['password_change_pending']['expires_at'] = time() - 1;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $response = $this->controller()->passwordAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));
        self::assertArrayNotHasKey('password_change_pending', $this->sessionData);
    }

    public function testTheSecondFactorComesBeforeThePasswordChoice(): void
    {
        $secret = Totp::generateSecret();
        $otp = $this->container->get('auth.otp');
        self::assertNotNull($otp->enable($this->userId(), $secret, Totp::code($secret, Totp::timeStep(time()) - 1)));

        self::assertSame('/signin/otp', $this->signIn('temporary-pass')->headers->get('Location'));

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'code' => Totp::code($secret, Totp::timeStep(time()))];
        $response = $this->controller()->otpAction(Request::fromGlobals());

        self::assertSame('/signin/password', $response->headers->get('Location'));
        self::assertArrayNotHasKey('user_id', $this->authData);

        $this->choosePassword(['password' => 'my-own-password', 'password_confirmation' => 'my-own-password']);
        self::assertSame($this->userId(), $this->authData['user_id']);
        self::assertSame(['mfa' => 'otp'], $this->authData['login_data']);
    }

    public function testAPasswordResetLinkEndsTheTemporaryPassword(): void
    {
        $token = $this->container->get('user.token')->generateToken($this->userId(), PasswordResetService::SUBJECT, 3600);

        self::assertTrue($this->container->get('auth.password-reset')->resetPassword($token, 'my-own-password'));

        self::assertSame('0', (string) $this->db->value('SELECT password_temporary FROM auth_user'));
        self::assertSame('/authorize?client_id=club', $this->signIn('my-own-password')->headers->get('Location'));
    }

    private function signIn(string $password): Response
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
        $this->controller()->signinAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'email' => 'jane@example.com', 'password' => $password];

        return $this->controller()->signinAction(Request::fromGlobals());
    }

    private function choosePassword(array $fields): Response
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
        $this->controller()->passwordAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $fields + ['csrf' => $this->sessionData['csrf_token']];

        return $this->controller()->passwordAction(Request::fromGlobals());
    }

    private function userId(): string
    {
        return (string) $this->db->value('SELECT id FROM auth_user');
    }

    private function controller(): SignController
    {
        $controller = new SignController();
        $controller->setContainer($this->container);

        return $controller;
    }

    private function statusOf(Response $response): int
    {
        return (new \ReflectionProperty(Response::class, 'status'))->getValue($response);
    }

    private function body(Response $response): string
    {
        return (new \ReflectionProperty(Response::class, 'body'))->getValue($response);
    }
}
