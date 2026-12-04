<?php

namespace App\Tests\User;

require_once __DIR__ . '/UserTestCase.php';

use App\Auth\Session\AuthBag;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\User\Controller\ProfileController;
use ReflectionProperty;

class ProfileControllerTest extends UserTestCase
{
    private array $authData = [];

    protected function setUp(): void
    {
        parent::setUp();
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

    protected function session(): Session
    {
        $authBag = new AuthBag();
        $authBag->initialize($this->authData);
        $session = $this->createMock(Session::class);
        $session->method('getBag')->willReturn($authBag);

        return $session;
    }

    public function testGuestIsRedirectedToSignIn(): void
    {
        $response = $this->controller()->indexAction();
        self::assertSame('/signin', $response->headers->get('Location'));
    }

    public function testShowsTheUserInformation(): void
    {
        $this->db->getHandler()->execute("INSERT INTO auth_user (id, email, name, password_hash, email_verified, firstname, lastname, created_at)
            VALUES ('user-123', 'jane@example.com', 'Jane Doe', 'x', 1, 'Jane', 'Doe', '2026-11-26 10:00:00')");
        $this->db->getHandler()->execute("INSERT INTO auth_role (id, label) VALUES ('coach', 'Coach <club>')");
        $this->db->getHandler()->execute("INSERT INTO auth_user_role (user_id, role_id) VALUES ('user-123', 'coach')");
        $this->authData['user_id'] = 'user-123';

        $body = $this->body($this->controller()->indexAction());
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
        $response = $this->controller()->indexAction();
        self::assertSame('/signin', $response->headers->get('Location'));
        self::assertArrayNotHasKey('user_id', $this->authData);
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
