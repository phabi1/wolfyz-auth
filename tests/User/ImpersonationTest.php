<?php

namespace App\Tests\User;

require_once __DIR__ . '/UserTestCase.php';

use App\Auth\Controller\ImpersonationController;
use App\Auth\Session\AuthBag;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\Core\Watchdog\WatchdogService;
use App\Oidc\PostLogoutRedirect;
use App\Oidc\Server\Entity\AuthCodeEntity;
use App\Oidc\Server\Entity\ClientEntity;
use App\Oidc\Server\Entity\RefreshTokenEntity;
use App\Oidc\Server\ImpersonationContext;
use App\Oidc\Server\Repository\AccessTokenRepository;
use App\Oidc\Server\Repository\AuthCodeRepository;
use App\Oidc\Server\Repository\RefreshTokenRepository;
use App\Oidc\Server\Repository\UserRepository as OidcUserRepository;
use App\User\Controller\ProfileController;
use App\User\Exception\UserNotFoundException;
use App\User\Exception\UserOperationForbiddenException;
use App\User\Exception\UserValidationException;
use App\User\Impersonation\ImpersonationService;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionProperty;

class ImpersonationTest extends UserTestCase
{
    private const CLUB = 'https://club.example.com/';

    private array $authData = [];
    private array $sessionData = [];
    private array $globals;
    private WatchdogService&MockObject $watchdog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->globals = [$_SERVER, $_GET, $_POST];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/impersonate'];
        $_GET = $_POST = [];
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        if (!defined('CONFIG_DIR')) {
            define('CONFIG_DIR', APP_DIR . '/config');
        }
        $handler = $this->db->getHandler();
        foreach ([
            'DROP TABLE auth_oauth_access_token',
            'DROP TABLE auth_oauth_auth_code',
            'CREATE TABLE auth_oauth_access_token (id TEXT PRIMARY KEY, user_id TEXT, impersonator_id TEXT NULL, revoked INTEGER DEFAULT 0)',
            'CREATE TABLE auth_oauth_auth_code (id TEXT PRIMARY KEY, user_id TEXT, impersonator_id TEXT NULL, revoked INTEGER DEFAULT 0)',
            'CREATE TABLE auth_impersonation_ticket (id TEXT PRIMARY KEY, token TEXT UNIQUE, actor_id TEXT,
                target_id TEXT, redirect_uri TEXT, expires_at DATETIME)',
            "INSERT INTO auth_user (id, email, name, firstname, lastname) VALUES
                ('admin-1', 'admin@example.com', 'Ada Admin', 'Ada', 'Admin'),
                ('admin-2', 'other@example.com', 'Otto Other', 'Otto', 'Other'),
                ('member-1', 'jane@example.com', 'Jane Doe', 'Jane', 'Doe'),
                ('boss-1', 'boss@example.com', 'Bo Boss', 'Bo', 'Boss')",
            "INSERT INTO auth_role (id, label) VALUES ('support', 'Support'), ('member', 'Member'), ('boss', 'Boss')",
            "INSERT INTO auth_role_permission (role_id, permission) VALUES
                ('support', 'users.impersonate'), ('support', 'event.view'),
                ('member', 'event.view'),
                ('boss', 'users.impersonate'), ('boss', 'event.view'), ('boss', 'billing.edit')",
            "INSERT INTO auth_user_role (user_id, role_id) VALUES
                ('admin-1', 'support'), ('admin-2', 'support'), ('member-1', 'member'), ('boss-1', 'boss')",
        ] as $sql) {
            $handler->execute($sql);
        }
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = $this->globals;
        ImpersonationContext::set(null);
    }

    protected function services(): array
    {
        $this->watchdog = $this->createMock(WatchdogService::class);
        $clients = $this->createMock(ClientRepositoryInterface::class);
        $clients->method('getClientEntity')->willReturnCallback(
            fn (string $id) => $id === 'club' ? new ClientEntity('club', 'Club', [self::CLUB], false) : null,
        );
        $redirects = new PostLogoutRedirect($clients);

        return [
            'watchdog' => ['factory' => fn () => $this->watchdog],
            'oidc.post-logout-redirect' => ['factory' => fn () => $redirects],
            'user.impersonation' => ['factory' => fn () => new ImpersonationService(
                $this->container->get('entity.manager'),
                $this->container->get('user.roles'),
                $redirects,
                'https://auth.example.com',
            )],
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

    // --- Tickets ---------------------------------------------------------------

    public function testATicketWorksOnceAndIsStoredHashed(): void
    {
        $url = $this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB);

        self::assertMatchesRegularExpression('#\Ahttps://auth\.example\.com/impersonate\?ticket=[0-9a-f]{64}\z#', $url);
        $token = $this->ticketOf($url);
        self::assertSame(hash('sha256', $token), $this->db->value('SELECT token FROM auth_impersonation_ticket'));
        self::assertSame(
            ['actor_id' => 'admin-1', 'target_id' => 'member-1', 'redirect_uri' => self::CLUB],
            $this->service()->consumeTicket($token),
        );
        self::assertNull($this->service()->consumeTicket($token), 'A ticket is used once.');
        self::assertNull($this->service()->consumeTicket('not-a-ticket'));
    }

    public function testAnExpiredTicketDoesNotWork(): void
    {
        $token = $this->ticketOf($this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB));
        $this->db->getHandler()->execute("UPDATE auth_impersonation_ticket SET expires_at = '2020-01-01 00:00:00'");

        self::assertNull($this->service()->consumeTicket($token));
    }

    public function testTheRedirectUriMustBeRegisteredForTheClient(): void
    {
        foreach ([['club', 'https://evil.example.com/'], ['unknown', self::CLUB], ['', '']] as [$client, $uri]) {
            try {
                $this->service()->createTicket('admin-1', 'member-1', $client, $uri);
                self::fail('The redirect URI is checked.');
            } catch (UserValidationException $e) {
                self::assertArrayHasKey('redirect_uri', $e->getErrors());
            }
        }
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_impersonation_ticket'));
    }

    public function testNobodyImpersonatesThemselves(): void
    {
        $this->expectException(UserOperationForbiddenException::class);
        $this->service()->createTicket('admin-1', 'admin-1', 'club', self::CLUB);
    }

    public function testNobodyImpersonatesAUserWithMorePermissions(): void
    {
        $this->expectException(UserOperationForbiddenException::class);
        $this->service()->createTicket('admin-1', 'boss-1', 'club', self::CLUB);
    }

    public function testAnAdministratorWithTheSamePermissionsCanBeImpersonated(): void
    {
        $this->service()->assertCanImpersonate('admin-1', 'admin-2');
        $this->service()->assertCanImpersonate('boss-1', 'admin-1');
        $this->addToAssertionCount(2);
    }

    public function testTheUserMustExist(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->service()->createTicket('admin-1', 'nobody', 'club', self::CLUB);
    }

    public function testRevokesOnlyTheTokensOfTheImpersonation(): void
    {
        $this->db->getHandler()->execute("INSERT INTO auth_oauth_access_token (id, user_id, impersonator_id) VALUES
            ('at-imp', 'member-1', 'admin-1'), ('at-own', 'member-1', NULL), ('at-other', 'member-1', 'admin-2')");
        $this->db->getHandler()->execute("INSERT INTO auth_oauth_refresh_token (id, access_token_id) VALUES
            ('rt-imp', 'at-imp'), ('rt-own', 'at-own')");
        $this->db->getHandler()->execute("INSERT INTO auth_oauth_auth_code (id, user_id, impersonator_id) VALUES
            ('code-imp', 'member-1', 'admin-1'), ('code-own', 'member-1', NULL)");

        $this->service()->revokeTokens('admin-1', 'member-1');

        self::assertSame(['at-imp'], $this->revoked('auth_oauth_access_token'));
        self::assertSame(['rt-imp'], $this->revoked('auth_oauth_refresh_token'));
        self::assertSame(['code-imp'], $this->revoked('auth_oauth_auth_code'));
    }

    // --- Tokens ----------------------------------------------------------------

    public function testTheClaimFollowsTheCodeAndTheRefreshes(): void
    {
        $definitions = $this->container->get('entity.definition');
        foreach (require APP_DIR . '/config/entities/oidc.php' as $name => $definition) {
            if (in_array($name, ['oidc-access-token', 'oidc-refresh-token', 'oidc-auth-code'], true)) {
                $definitions->register($name, $definition);
            }
        }
        foreach ([
            'DROP TABLE auth_oauth_access_token',
            'DROP TABLE auth_oauth_auth_code',
            'DROP TABLE auth_oauth_refresh_token',
            'CREATE TABLE auth_oauth_access_token (id TEXT PRIMARY KEY, client_id TEXT, user_id TEXT, impersonator_id TEXT NULL,
                scopes TEXT, expires_at DATETIME, revoked INTEGER DEFAULT 0)',
            'CREATE TABLE auth_oauth_auth_code (id TEXT PRIMARY KEY, client_id TEXT, user_id TEXT, impersonator_id TEXT NULL,
                scopes TEXT, nonce TEXT NULL, expires_at DATETIME, revoked INTEGER DEFAULT 0)',
            'CREATE TABLE auth_oauth_refresh_token (id TEXT PRIMARY KEY, access_token_id TEXT, expires_at DATETIME, revoked INTEGER DEFAULT 0)',
        ] as $sql) {
            $this->db->getHandler()->execute($sql);
        }
        $entityManager = $this->container->get('entity.manager');
        $client = new ClientEntity('club', 'Club', [self::CLUB], false);
        $codes = new AuthCodeRepository($entityManager);
        $tokens = new AccessTokenRepository($entityManager, null, null, null, null, new OidcUserRepository($entityManager));
        $refreshTokens = new RefreshTokenRepository($entityManager);

        // /authorize, impersonated session
        ImpersonationContext::set('admin-1');
        $code = new AuthCodeEntity();
        $code->setIdentifier('code-1');
        $code->setClient($client);
        $code->setUserIdentifier('member-1');
        $code->setExpiryDateTime(new \DateTimeImmutable('+10 minutes'));
        $codes->persistNewAuthCode($code);

        // /token, authorization_code grant (another request)
        ImpersonationContext::set(null);
        self::assertFalse($codes->isAuthCodeRevoked('code-1'));
        $token = $tokens->getNewToken($client, [], 'member-1');
        self::assertSame(['id' => 'admin-1', 'username' => 'admin@example.com'], $token->getImpersonator());
        $token->setIdentifier('at-1');
        $token->setExpiryDateTime(new \DateTimeImmutable('+1 hour'));
        $tokens->persistNewAccessToken($token);
        $refreshToken = new RefreshTokenEntity();
        $refreshToken->setIdentifier('rt-1');
        $refreshToken->setAccessToken($token);
        $refreshToken->setExpiryDateTime(new \DateTimeImmutable('+1 day'));
        $refreshTokens->persistNewRefreshToken($refreshToken);
        self::assertSame('admin-1', $this->db->value("SELECT impersonator_id FROM auth_oauth_access_token WHERE id = 'at-1'"));

        // /token, refresh_token grant
        ImpersonationContext::set(null);
        self::assertFalse($refreshTokens->isRefreshTokenRevoked('rt-1'));
        self::assertSame('admin-1', $tokens->getNewToken($client, [], 'member-1')->getImpersonator()['id'] ?? null);

        // Tokens of the user's own sessions, and of the client itself, have no impersonator.
        ImpersonationContext::set(null);
        self::assertNull($tokens->getNewToken($client, [], 'member-1')->getImpersonator());
        ImpersonationContext::set('admin-1');
        self::assertNull($tokens->getNewToken($client, [], null)->getImpersonator());
    }

    // --- Session ---------------------------------------------------------------

    public function testTheSessionKeepsTheAdministratorAside(): void
    {
        $this->authData = ['user_id' => 'admin-1', 'login_type' => 'local', 'login_data' => ['mfa' => 'otp']];
        $authentication = $this->container->get('auth.authentication');

        $authentication->startImpersonation('member-1');
        $identity = $authentication->getIdentity();
        self::assertSame('member-1', $identity->getId());
        self::assertSame('admin-1', $identity->getImpersonatorId());
        self::assertSame('impersonation', $this->authData['login_type']);

        self::assertSame(['impersonator_id' => 'admin-1', 'user_id' => 'member-1'], $authentication->stopImpersonation());
        self::assertSame(['user_id' => 'admin-1', 'login_type' => 'local', 'login_data' => ['mfa' => 'otp']], $this->authData);
        self::assertFalse($authentication->getIdentity()->isImpersonated());
        self::assertNull($authentication->stopImpersonation(), 'Nothing to stop.');
    }

    public function testNoNestedImpersonation(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $authentication = $this->container->get('auth.authentication');
        $authentication->startImpersonation('member-1');

        $this->expectException(\LogicException::class);
        $authentication->startImpersonation('admin-2');
    }

    public function testSigningOutEndsEverything(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $authentication = $this->container->get('auth.authentication');
        $authentication->startImpersonation('member-1');

        $authentication->logout();

        self::assertSame([], $this->authData);
        self::assertTrue($authentication->getIdentity()->isGuest());
    }

    // --- Browser ---------------------------------------------------------------

    public function testStartsTheImpersonationInTheAdministratorsBrowser(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $this->watchdog->expects(self::once())->method('info')
            ->with('Impersonation started', ['impersonator_id' => 'admin-1', 'user_id' => 'member-1']);

        $response = $this->start($this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB));

        self::assertSame(self::CLUB, $response->headers->get('Location'));
        self::assertSame('member-1', $this->authData['user_id']);
        self::assertSame('admin-1', $this->authData['impersonator']['user_id']);
    }

    public function testTheTicketOfAnotherAdministratorIsRefused(): void
    {
        $this->authData = ['user_id' => 'admin-2'];
        $response = $this->start($this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB));

        self::assertSame(403, $this->httpStatus($response));
        self::assertSame('admin-2', $this->authData['user_id']);
        self::assertStringContainsString('créé par un autre administrateur', $this->body($response));
    }

    public function testAnInvalidTicketShowsAnError(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $response = $this->start('https://auth.example.com/impersonate?ticket=' . str_repeat('a', 64));

        self::assertSame(400, $this->httpStatus($response));
        self::assertSame('no-store', $response->headers->get('Cache-Control'));
        self::assertSame('admin-1', $this->authData['user_id']);
    }

    public function testTheRolesAreCheckedAgainWhenTheTicketIsUsed(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $url = $this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB);
        $this->db->getHandler()->execute("INSERT INTO auth_role_permission (role_id, permission) VALUES ('member', 'billing.edit')");

        self::assertSame(403, $this->httpStatus($this->start($url)));
        self::assertSame('admin-1', $this->authData['user_id']);
    }

    public function testAGuestSignsInFirstAndKeepsTheTicket(): void
    {
        $url = $this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB);
        $response = $this->start($url);

        self::assertSame('/signin', $response->headers->get('Location'));
        self::assertSame('/impersonate?ticket=' . $this->ticketOf($url), $this->sessionData['pending_authorize']);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM auth_impersonation_ticket'), 'Not used yet.');
    }

    public function testStopsTheImpersonationAndRevokesItsTokens(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $this->start($this->service()->createTicket('admin-1', 'member-1', 'club', self::CLUB));
        $this->db->getHandler()->execute("INSERT INTO auth_oauth_access_token (id, user_id, impersonator_id) VALUES ('at-imp', 'member-1', 'admin-1')");

        $_GET = ['client_id' => 'club', 'redirect_uri' => self::CLUB];
        $response = $this->controller()->stopAction(Request::fromGlobals());

        self::assertSame(self::CLUB, $response->headers->get('Location'));
        self::assertSame('admin-1', $this->authData['user_id']);
        self::assertArrayNotHasKey('impersonator', $this->authData);
        self::assertSame(['at-imp'], $this->revoked('auth_oauth_access_token'));
    }

    public function testStopIgnoresAnUnregisteredRedirect(): void
    {
        $_GET = ['client_id' => 'club', 'redirect_uri' => 'https://evil.example.com/'];
        $response = $this->controller()->stopAction(Request::fromGlobals());

        self::assertSame('/profile', $response->headers->get('Location'));
    }

    public function testTheProfileShowsTheBannerAndProtectsTheSecrets(): void
    {
        $this->authData = ['user_id' => 'admin-1'];
        $this->container->get('auth.authentication')->startImpersonation('member-1');
        $this->db->getHandler()->execute('CREATE TABLE auth_user_otp (user_id TEXT PRIMARY KEY, secret TEXT, enabled_at DATETIME,
            last_step INTEGER NULL, failed_attempts INTEGER DEFAULT 0, locked_until DATETIME NULL)');
        $profile = new ProfileController();
        $profile->setContainer($this->container);

        foreach (['passwordAction', 'otpAction'] as $action) {
            $response = $profile->$action(Request::fromGlobals());
            self::assertSame('/profile', $response->headers->get('Location'), $action);
        }
        $body = $this->body($profile->indexAction(Request::fromGlobals()));
        self::assertStringContainsString('Vous êtes connecté en tant que Jane Doe (jane@example.com), par Ada Admin (admin@example.com).', $body);
        self::assertStringContainsString('/impersonate/stop', $body);
        self::assertStringContainsString('pas disponible', $body);
    }

    private function start(string $url): Response
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $_GET);

        return $this->controller()->startAction(Request::fromGlobals());
    }

    private function ticketOf(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['ticket'];
    }

    /** @return string[] */
    private function revoked(string $table): array
    {
        return array_column($this->db->rows("SELECT id FROM {$table} WHERE revoked = 1 ORDER BY id"), 'id');
    }

    private function service(): ImpersonationService
    {
        return $this->container->get('user.impersonation');
    }

    private function controller(): ImpersonationController
    {
        $controller = new ImpersonationController();
        $controller->setContainer($this->container);

        return $controller;
    }

    private function httpStatus(Response $response): int
    {
        return (new ReflectionProperty(Response::class, 'status'))->getValue($response);
    }

    private function body(Response $response): string
    {
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    }
}
