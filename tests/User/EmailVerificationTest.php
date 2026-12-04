<?php

namespace App\Tests\User;

require_once __DIR__ . '/UserTestCase.php';

use App\Auth\Controller\EmailController;
use App\Auth\Controller\SignController;
use App\Auth\Email\EmailVerificationService;
use App\Auth\Session\AuthBag;
use App\Core\Config\Parameters;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Mail\Mailer;
use App\Core\Session\Session;
use App\User\Controller\ProfileController;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionProperty;

class EmailVerificationTest extends UserTestCase
{
    private Mailer&MockObject $mailer;
    private bool $mailConfigured = true;
    /** @var array<array{to: string, url: string}> */
    private array $sent = [];
    private array $authData = [];
    private array $sessionData = [];
    private array $globals;

    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->globals = [$_SERVER, $_GET, $_POST];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'];
        $_GET = $_POST = [];
        $this->db->getHandler()->execute('CREATE TABLE auth_user_otp (
            user_id TEXT PRIMARY KEY, secret TEXT NOT NULL, enabled_at DATETIME NOT NULL,
            last_step INTEGER NULL, failed_attempts INTEGER NOT NULL DEFAULT 0, locked_until DATETIME NULL
        )');
        $this->container->get('entity.manager')->getRepository('user')->insert([
            'id' => 'user-123', 'email' => 'new@example.com', 'name' => 'Jane Doe',
            'password_hash' => 'secret-password', 'firstname' => 'Jane', 'lastname' => 'Doe', 'email_verified' => false,
        ]);
        $this->db->getHandler()->execute("INSERT INTO auth_user_provider (user_id, auth_provider_id, value) VALUES ('user-123', 'local', 'new@example.com')");
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = $this->globals;
    }

    protected function services(): array
    {
        $this->mailer = $this->createMock(Mailer::class);
        $this->mailer->method('isConfigured')->willReturnCallback(fn () => $this->mailConfigured);
        $this->mailer->method('sendMail')->willReturnCallback(function (string $to, string $template, array $variables, array $options = []): bool {
            self::assertSame('auth/email/verify', $template);
            $this->sent[] = ['to' => $to, 'url' => $variables['url'], 'contactEmail' => $variables['contactEmail'], 'options' => $options];
            return true;
        });

        return [
            'mailer' => ['factory' => fn () => $this->mailer],
            'parameters' => ['factory' => fn () => new Parameters([
                'base_url' => 'https://auth.example.com/',
                'contact' => ['email' => 'contact@club.example'],
            ])],
        ];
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

    public function testTheLinkVerifiesTheAddressOnce(): void
    {
        self::assertTrue($this->service()->sendLink('user-123'));
        self::assertCount(1, $this->sent);
        self::assertSame('new@example.com', $this->sent[0]['to']);
        self::assertMatchesRegularExpression('#\Ahttps://auth\.example\.com/auth/email/verify\?token=[0-9a-f]{64}\z#', $this->sent[0]['url']);
        $row = $this->db->row("SELECT * FROM auth_user_token WHERE token_type = 'email-verification'");
        self::assertSame(hash('sha256', $this->token()), $row->token, 'Stored hashed.');
        self::assertEqualsWithDelta(time() + EmailVerificationService::TTL, strtotime($row->expires_at), 5);

        self::assertSame('user-123', $this->service()->verify($this->token()));
        self::assertTrue($this->user()->email_verified);
        self::assertNull($this->service()->verify($this->token()), 'Single use.');
    }

    public function testTheEmailGivesTheClubContact(): void
    {
        $this->service()->sendLink('user-123');
        self::assertSame('contact@club.example', $this->sent[0]['contactEmail']);
        self::assertSame(['reply_to' => ['email' => 'contact@club.example']], $this->sent[0]['options']);

        $view = $this->container->get('view');
        $variables = ['email' => 'new@example.com', 'url' => 'https://auth.example.com/auth/email/verify?token=abc', 'contactEmail' => 'contact@club.example'];
        self::assertSame('Confirmez votre adresse e-mail Wolf Auth', trim($view->render('mails/auth/email/verify.subject', $variables)));
        $html = $view->render('mails/auth/email/verify.html', $variables);
        self::assertStringContainsString('href="https://auth.example.com/auth/email/verify?token=abc"', $html);
        self::assertStringContainsString('à <a href="mailto:contact@club.example">contact@club.example</a>.', $html);
        self::assertStringContainsString("Si vous avez besoin d'aide, contactez le club à contact@club.example.", $view->render('mails/auth/email/verify.text', $variables));

        $withoutContact = ['contactEmail' => null] + $variables;
        self::assertStringNotContainsString('contactez le club', $view->render('mails/auth/email/verify.text', $withoutContact));
        self::assertStringNotContainsString('mailto', $view->render('mails/auth/email/verify.html', $withoutContact));
    }

    public function testANewLinkRevokesThePreviousOnes(): void
    {
        $this->service()->sendLink('user-123');
        $first = $this->token();
        $this->service()->sendLink('user-123');
        self::assertNull($this->service()->verify($first));
        self::assertSame('user-123', $this->service()->verify($this->token()));
    }

    public function testNothingIsSentToAVerifiedAddressOrWithoutMailer(): void
    {
        $this->mailConfigured = false;
        self::assertFalse($this->service()->sendLink('user-123'));
        $this->mailConfigured = true;
        $this->container->get('entity.manager')->getRepository('user')->update('user-123', ['email_verified' => true]);
        self::assertFalse($this->service()->sendLink('user-123'));
        self::assertSame([], $this->sent);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_user_token'));
    }

    public function testExpiredOrUnknownLinksAreRefused(): void
    {
        $this->service()->sendLink('user-123');
        $this->db->getHandler()->execute("UPDATE auth_user_token SET expires_at = '2000-01-01 00:00:00'");
        self::assertNull($this->service()->verify($this->token()));
        self::assertNull($this->service()->verify(str_repeat('0', 64)));
        self::assertNull($this->service()->verify('not-a-token'));
        self::assertFalse($this->user()->email_verified);
    }

    public function testAnAdminEmailChangeRevokesPendingLinks(): void
    {
        $this->service()->sendLink('user-123');
        $this->container->get('user.admin')->update('user-123', ['email' => 'other@example.com'], null);
        self::assertNull($this->service()->verify($this->token()));
    }

    public function testVerifyPage(): void
    {
        $this->service()->sendLink('user-123');
        $_GET = ['token' => $this->token()];
        $response = $this->emailController()->verifyAction(Request::fromGlobals());
        self::assertSame(200, $this->responseStatus($response));
        self::assertStringContainsString('Votre adresse e-mail est vérifiée.', $this->body($response));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));

        $response = $this->emailController()->verifyAction(Request::fromGlobals());
        self::assertSame(400, $this->responseStatus($response));
        self::assertStringContainsString('invalide ou a expiré', $this->body($response));
    }

    public function testChangingTheEmailFromTheProfileSendsALink(): void
    {
        $this->container->get('entity.manager')->getRepository('user')->update('user-123', ['email_verified' => true]);
        $this->authData['user_id'] = 'user-123';
        $this->emailChangedNotifier->expects(self::once())->method('notify')->with('new@example.com', 'changed@example.com');
        $this->profileController()->editAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'firstname' => 'Jane', 'lastname' => 'Doe',
            'email' => 'changed@example.com', 'password' => 'secret-password'];
        $this->profileController()->editAction(Request::fromGlobals());

        self::assertFalse($this->user()->email_verified);
        self::assertSame('changed@example.com', $this->sent[0]['to'] ?? null);
        self::assertStringContainsString('Un lien de vérification a été envoyé à changed@example.com.', $this->sessionData['profile_flash']);
    }

    public function testResendFromTheProfileIsThrottled(): void
    {
        $this->authData['user_id'] = 'user-123';
        $profile = $this->body($this->profileController()->indexAction(Request::fromGlobals()));
        self::assertStringContainsString('/profile/email/verification', $profile);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token']];
        $response = $this->profileController()->emailVerificationAction(Request::fromGlobals());
        self::assertSame('/profile', $response->headers->get('Location'));
        self::assertCount(1, $this->sent);
        self::assertStringContainsString('Un lien de vérification a été envoyé', $this->sessionData['profile_flash']);

        $this->profileController()->emailVerificationAction(Request::fromGlobals());
        self::assertCount(1, $this->sent, 'Not twice within a minute.');
        self::assertStringContainsString('patienter une minute', $this->sessionData['profile_flash']);

        // The limit is per user, not per session.
        $this->sessionData = ['csrf_token' => $this->sessionData['csrf_token']];
        $this->profileController()->emailVerificationAction(Request::fromGlobals());
        self::assertCount(1, $this->sent, 'Not twice within a minute, even from another session.');

        $this->aMinutePasses();
        $_POST = ['csrf' => 'forged'];
        $this->profileController()->emailVerificationAction(Request::fromGlobals());
        self::assertCount(1, $this->sent, 'CSRF checked.');

        $_POST = ['csrf' => $this->sessionData['csrf_token']];
        $this->profileController()->emailVerificationAction(Request::fromGlobals());
        self::assertCount(2, $this->sent, 'Allowed again after a minute.');
    }

    public function testSentRecently(): void
    {
        self::assertFalse($this->service()->sentRecently('user-123'));
        $this->service()->sendLink('user-123');
        self::assertTrue($this->service()->sentRecently('user-123'));
        self::assertFalse($this->service()->sentRecently('other-user'));
        $this->aMinutePasses();
        self::assertFalse($this->service()->sentRecently('user-123'));
    }

    /** Ages the stored links by RESEND_DELAY + 1 seconds. */
    private function aMinutePasses(): void
    {
        $expiresAt = $this->db->value("SELECT expires_at FROM auth_user_token WHERE token_type = 'email-verification'");
        $this->db->getHandler()->execute(sprintf(
            "UPDATE auth_user_token SET expires_at = '%s' WHERE token_type = 'email-verification'",
            date('Y-m-d H:i:s', strtotime($expiresAt) - EmailVerificationService::RESEND_DELAY - 1),
        ));
    }

    public function testSignupSendsALinkToTheNewAccount(): void
    {
        $controller = new SignController();
        $controller->setContainer($this->container);
        $_SERVER['REQUEST_URI'] = '/signup';
        $controller->signupAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'email' => 'signup@example.com',
            'password' => 'secret-password', 'firstname' => 'Sam', 'lastname' => 'Doe'];
        $response = $controller->signupAction(Request::fromGlobals());

        self::assertSame('/', $response->headers->get('Location'), 'Signed up and signed in.');
        self::assertSame('signup@example.com', $this->sent[0]['to'] ?? null);
        $userId = $this->authData['user_id'];
        self::assertTrue($this->service()->sentRecently($userId), 'Counts for the resend limit.');
        self::assertSame($userId, $this->service()->verify($this->token()));
    }

    public function testSignupSucceedsEvenIfTheLinkCannotBeSent(): void
    {
        $this->mailConfigured = false;
        $controller = new SignController();
        $controller->setContainer($this->container);
        $controller->signupAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'email' => 'signup@example.com',
            'password' => 'secret-password', 'firstname' => 'Sam', 'lastname' => 'Doe'];
        $response = $controller->signupAction(Request::fromGlobals());

        self::assertSame('/', $response->headers->get('Location'));
        self::assertSame([], $this->sent);
        self::assertFalse($this->service()->sentRecently($this->authData['user_id']));
    }

    public function testNoResendButtonOnceVerified(): void
    {
        $this->container->get('entity.manager')->getRepository('user')->update('user-123', ['email_verified' => true]);
        $this->authData['user_id'] = 'user-123';
        $profile = $this->body($this->profileController()->indexAction(Request::fromGlobals()));
        self::assertStringNotContainsString('/profile/email/verification', $profile);
    }

    private function service(): EmailVerificationService
    {
        return $this->container->get('auth.email-verification');
    }

    private function token(): string
    {
        $url = end($this->sent)['url'];

        return substr($url, strpos($url, 'token=') + 6);
    }

    private function user(): \stdClass
    {
        return $this->container->get('entity.manager')->getRepository('user')->findById('user-123');
    }

    private function emailController(): EmailController
    {
        $controller = new EmailController();
        $controller->setContainer($this->container);
        return $controller;
    }

    private function profileController(): ProfileController
    {
        $controller = new ProfileController();
        $controller->setContainer($this->container);
        return $controller;
    }

    private function responseStatus(Response $response): int
    {
        return (new ReflectionProperty(Response::class, 'status'))->getValue($response);
    }

    private function body(Response $response): string
    {
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    }
}
