<?php

namespace App\Tests\User;

require_once __DIR__ . '/UserTestCase.php';

use App\Auth\Password\PasswordChangedNotifier;
use App\Auth\Password\PasswordResetService;
use App\Auth\Session\AuthBag;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\User\Controller\ProfileController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionProperty;

class ProfileControllerTest extends UserTestCase
{
    private array $authData = [];
    private array $sessionData = [];
    private array $globals;
    private PasswordChangedNotifier&MockObject $notifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->globals = [$_SERVER, $_GET, $_POST];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/profile/edit'];
        $_GET = $_POST = [];
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->db->getHandler()->execute('CREATE TABLE auth_user_token (
            id TEXT PRIMARY KEY, user_id TEXT, token_type TEXT, token TEXT UNIQUE, expires_at DATETIME
        )');
        $this->db->getHandler()->execute('CREATE TABLE auth_user_otp (
            user_id TEXT PRIMARY KEY, secret TEXT NOT NULL, enabled_at DATETIME NOT NULL,
            last_step INTEGER NULL, failed_attempts INTEGER NOT NULL DEFAULT 0, locked_until DATETIME NULL
        )');
    }

    protected function services(): array
    {
        $this->notifier = $this->createMock(PasswordChangedNotifier::class);

        return ['auth.password-changed-notifier' => ['factory' => fn () => $this->notifier]];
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

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = $this->globals;
    }

    public function testGuestIsRedirectedToSignIn(): void
    {
        $response = $this->controller()->indexAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));
    }

    public function testShowsTheUserInformation(): void
    {
        $this->db->getHandler()->execute("INSERT INTO auth_user (id, email, name, password_hash, email_verified, firstname, lastname, created_at)
            VALUES ('user-123', 'jane@example.com', 'Jane Doe', 'x', 1, 'Jane', 'Doe', '2026-11-26 10:00:00')");
        $this->db->getHandler()->execute("INSERT INTO auth_role (id, label) VALUES ('coach', 'Coach <club>')");
        $this->db->getHandler()->execute("INSERT INTO auth_user_role (user_id, role_id) VALUES ('user-123', 'coach')");
        $this->authData['user_id'] = 'user-123';

        $body = $this->body($this->controller()->indexAction(Request::fromGlobals()));
        self::assertStringContainsString('Jane', $body);
        self::assertStringContainsString('Doe', $body);
        self::assertStringContainsString('jane@example.com', $body);
        self::assertStringContainsString('vérifiée', $body);
        self::assertStringContainsString('Coach &lt;club&gt;', $body, 'Role labels are escaped.');
        self::assertStringContainsString('26/11/2026', $body);
        self::assertStringContainsString('/profile/otp', $body);
    }

    public function testDeletedAccountIsSignedOut(): void
    {
        $this->authData['user_id'] = 'deleted-user';
        $response = $this->controller()->indexAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));
        self::assertArrayNotHasKey('user_id', $this->authData);
    }

    public function testEditsNamesWithoutPassword(): void
    {
        $this->signInAs();
        $form = $this->controller()->editAction(Request::fromGlobals());
        self::assertStringContainsString('value="Jane"', $this->body($form));

        $response = $this->post(['firstname' => ' Janet ', 'lastname' => 'Smith', 'email' => 'jane@example.com']);
        self::assertSame('/profile', $response->headers->get('Location'));
        $user = $this->user();
        self::assertSame('Janet', $user->firstname);
        self::assertSame('Smith', $user->lastname);
        self::assertSame('Janet Smith', $user->name);
        self::assertTrue($user->email_verified, 'The email did not change: still verified.');

        $profile = $this->body($this->controller()->indexAction(Request::fromGlobals()));
        self::assertStringContainsString('Vos informations ont été mises à jour.', $profile);
        self::assertArrayNotHasKey('profile_flash', $this->sessionData, 'The message is shown once.');
    }

    public function testChangingTheEmailRequiresThePasswordAndUnverifiesIt(): void
    {
        $this->signInAs();
        $response = $this->post(['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'new@example.com', 'password' => 'wrong-password']);
        self::assertSame(400, $this->responseStatus($response));
        self::assertStringContainsString('Votre mot de passe actuel est nécessaire', $this->body($response));
        self::assertStringContainsString('value="new@example.com"', $this->body($response), 'The typed values are kept.');
        self::assertSame('jane@example.com', $this->user()->email);

        $response = $this->post(['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'new@example.com', 'password' => 'secret-password']);
        self::assertSame('/profile', $response->headers->get('Location'));
        self::assertSame('new@example.com', $this->user()->email);
        self::assertFalse($this->user()->email_verified);
        self::assertSame('new@example.com', $this->db->value("SELECT value FROM auth_user_provider WHERE user_id = 'user-123'"));
    }

    public function testRejectsInvalidValues(): void
    {
        $this->db->getHandler()->execute("INSERT INTO auth_user (id, email, name, password_hash) VALUES ('other', 'taken@example.com', 'Other', 'x')");
        $this->signInAs();

        $response = $this->post(['firstname' => '', 'lastname' => 'Doe', 'email' => 'taken@example.com', 'password' => 'secret-password']);
        self::assertSame(400, $this->responseStatus($response));
        $body = $this->body($response);
        self::assertStringContainsString('Ce champ est obligatoire.', $body);
        self::assertStringContainsString('Un compte existe déjà avec cette adresse e-mail.', $body);
        self::assertStringContainsString('aria-invalid="true"', $body);
        self::assertSame('Jane', $this->user()->firstname);
        self::assertSame('jane@example.com', $this->user()->email);
    }

    public function testRejectsAnInvalidCsrfToken(): void
    {
        $this->signInAs();
        $this->controller()->editAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => 'forged', 'firstname' => 'Mallory', 'lastname' => 'Doe', 'email' => 'jane@example.com'];
        $response = $this->controller()->editAction(Request::fromGlobals());
        self::assertSame(403, $this->responseStatus($response));
        self::assertSame('Jane', $this->user()->firstname);
    }

    public function testChangesThePasswordAndRevokesResetLinks(): void
    {
        $this->signInAs();
        $resetToken = $this->container->get('user.token')->generateToken('user-123', PasswordResetService::SUBJECT, 3600);
        $this->notifier->expects(self::once())->method('notify')->with('jane@example.com');

        $response = $this->postPassword(['current_password' => 'secret-password', 'password' => 'new-password', 'password_confirmation' => 'new-password']);
        self::assertSame('/profile', $response->headers->get('Location'));
        $auth = $this->container->get('auth.authentication');
        self::assertTrue($auth->verifyPassword('user-123', 'new-password'));
        self::assertFalse($auth->verifyPassword('user-123', 'secret-password'));
        self::assertFalse($this->container->get('user.token')->validateToken($resetToken, PasswordResetService::SUBJECT));
        self::assertSame('Votre mot de passe a été modifié.', $this->sessionData['profile_flash']);
    }

    #[DataProvider('invalidPasswordChanges')]
    public function testRejectsInvalidPasswordChanges(array $fields, string $message): void
    {
        $this->signInAs();
        $this->notifier->expects(self::never())->method('notify');
        $response = $this->postPassword($fields);
        self::assertSame(400, $this->responseStatus($response));
        self::assertStringContainsString($message, $this->body($response));
        self::assertTrue($this->container->get('auth.authentication')->verifyPassword('user-123', 'secret-password'));
    }

    public static function invalidPasswordChanges(): array
    {
        return [
            'wrong current password' => [['current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password'], 'Mot de passe incorrect.'],
            'too short' => [['current_password' => 'secret-password', 'password' => 'short', 'password_confirmation' => 'short'], 'entre 8 et 72 octets'],
            'too long' => [['current_password' => 'secret-password', 'password' => str_repeat('a', 73), 'password_confirmation' => str_repeat('a', 73)], 'entre 8 et 72 octets'],
            'mismatch' => [['current_password' => 'secret-password', 'password' => 'new-password', 'password_confirmation' => 'other-password'], 'ne correspondent pas'],
        ];
    }

    public function testPasswordChangeRejectsAnInvalidCsrfToken(): void
    {
        $this->signInAs();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => 'forged', 'current_password' => 'secret-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'];
        self::assertSame(403, $this->responseStatus($this->controller()->passwordAction(Request::fromGlobals())));
        self::assertTrue($this->container->get('auth.authentication')->verifyPassword('user-123', 'secret-password'));
    }

    public function testGuestCannotEdit(): void
    {
        $response = $this->controller()->editAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));
        $response = $this->controller()->passwordAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));
    }

    private function postPassword(array $fields): Response
    {
        $this->controller()->passwordAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $fields + ['csrf' => $this->sessionData['csrf_token']];

        return $this->controller()->passwordAction(Request::fromGlobals());
    }

    private function signInAs(): void
    {
        $this->container->get('entity.manager')->getRepository('user')->insert([
            'id' => 'user-123', 'email' => 'jane@example.com', 'name' => 'Jane Doe',
            'password_hash' => 'secret-password', 'firstname' => 'Jane', 'lastname' => 'Doe', 'email_verified' => true,
        ]);
        $this->db->getHandler()->execute("INSERT INTO auth_user_provider (user_id, auth_provider_id, value) VALUES ('user-123', 'local', 'jane@example.com')");
        $this->authData['user_id'] = 'user-123';
    }

    private function post(array $fields): Response
    {
        $this->controller()->editAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $fields + ['csrf' => $this->sessionData['csrf_token']];
        $response = $this->controller()->editAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];

        return $response;
    }

    private function user(): \stdClass
    {
        return $this->container->get('entity.manager')->getRepository('user')->findById('user-123');
    }

    private function responseStatus(Response $response): int
    {
        return (new ReflectionProperty(Response::class, 'status'))->getValue($response);
    }

    private function controller(): ProfileController
    {
        $controller = new ProfileController();
        $controller->setContainer($this->container);
        return $controller;
    }

    private function body(Response $response): string
    {
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    }
}
