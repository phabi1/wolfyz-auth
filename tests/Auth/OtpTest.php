<?php

namespace App\Tests\Auth;

use App\Auth\Controller\SignController;
use App\Auth\Otp\OtpSecretCipher;
use App\Auth\Otp\OtpService;
use App\Auth\Otp\Totp;
use App\Auth\Session\AuthBag;
use App\Core\Config\Parameters;
use App\Core\Db\Db;
use App\Core\Db\Handler\PdoHandler;
use App\Core\Di\Container;
use App\Core\Entity\EntityDefinition;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Session\Session;
use App\User\Controller\ProfileController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class OtpTest extends TestCase
{
    /** RFC 6238 appendix B secret ("12345678901234567890"), base32-encoded. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private Db $db;
    private Container $container;
    private array $sessionData;
    private array $authData;
    private array $globals;
    private int $now;

    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 2));
        }
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->globals = [$_SERVER, $_GET, $_POST];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/signin'];
        $_GET = $_POST = [];
        $this->now = 1_800_000_000;
        $handler = new class('sqlite::memory:') extends PdoHandler {
            public function execute($sql)
            {
                return parent::execute($sql === 'START TRANSACTION' ? 'BEGIN TRANSACTION' : $sql);
            }
        };
        $handler->execute('CREATE TABLE auth_user (
            id TEXT PRIMARY KEY, email TEXT UNIQUE, name TEXT, password_hash TEXT, password_temporary INTEGER NOT NULL DEFAULT 0,
            email_verified INTEGER DEFAULT 0, firstname TEXT, lastname TEXT
        )');
        $handler->execute('CREATE TABLE auth_user_token (
            id TEXT PRIMARY KEY, user_id TEXT, token_type TEXT, token TEXT UNIQUE, expires_at DATETIME
        )');
        $handler->execute('CREATE TABLE auth_user_otp (
            user_id TEXT PRIMARY KEY, secret TEXT NOT NULL, enabled_at DATETIME NOT NULL,
            last_step INTEGER NULL, failed_attempts INTEGER NOT NULL DEFAULT 0, locked_until DATETIME NULL
        )');
        $this->db = new Db($handler);
        $definitions = new EntityDefinition();
        foreach (require APP_DIR . '/config/entities/user.php' as $name => $definition) {
            $definitions->register($name, $definition);
        }

        $this->sessionData = [];
        $this->authData = [];
        $authBag = new AuthBag();
        $authBag->initialize($this->authData);
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(fn ($key, $default = null) => $this->sessionData[$key] ?? $default);
        $session->method('has')->willReturnCallback(fn ($key) => isset($this->sessionData[$key]));
        $session->method('set')->willReturnCallback(function ($key, $value): void {
            $this->sessionData[$key] = $value;
        });
        $session->method('remove')->willReturnCallback(function ($key): void {
            unset($this->sessionData[$key]);
        });
        $session->method('getBag')->willReturn($authBag);

        $this->container = new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/user.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'db' => ['factory' => fn () => $this->db],
                'entity.definition' => ['factory' => fn () => $definitions],
                'session' => ['factory' => fn () => $session],
                'parameters' => ['factory' => fn () => new Parameters([
                    'auth' => ['oidc' => ['encryption_key' => 'test-encryption-key']],
                ])],
                'auth.otp' => [
                    'factory' => fn ($entities, $cipher) => new OtpService($entities, $cipher, 'Wolf Auth', fn (): int => $this->now),
                    'arguments' => ['@entity.manager', '@auth.otp.cipher'],
                ],
            ],
        ));
        $this->container->get('entity.manager')->getRepository('user')->insert([
            'id' => 'user-123', 'email' => 'jane@example.com', 'name' => 'Jane',
            'password_hash' => 'secret-password',
        ]);
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST] = $this->globals;
    }

    #[DataProvider('rfcVectors')]
    public function testMatchesRfc6238Vectors(int $time, string $code): void
    {
        self::assertSame($code, Totp::code(self::RFC_SECRET, Totp::timeStep($time)));
    }

    public static function rfcVectors(): array
    {
        // The 8-digit RFC values truncated to the 6 digits authenticator apps show.
        return [[59, '287082'], [1111111109, '081804'], [1234567890, '005924'], [2000000000, '279037']];
    }

    public function testBase32RoundTripAndSecretFormat(): void
    {
        self::assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));
        self::assertSame('12345678901234567890', Totp::base32Decode(strtolower(self::RFC_SECRET)));
        self::assertMatchesRegularExpression('/\A[A-Z2-7]{32}\z/', Totp::generateSecret());
    }

    public function testVerifyAcceptsOneStepOfDriftAndRefusesReplay(): void
    {
        $step = Totp::timeStep(1_800_000_000);
        $previous = Totp::code(self::RFC_SECRET, $step - 1);
        self::assertSame($step - 1, Totp::verify(self::RFC_SECRET, $previous, 1_800_000_000));
        self::assertSame($step + 1, Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step + 1), 1_800_000_000));
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $step - 2), 1_800_000_000));
        self::assertNull(Totp::verify(self::RFC_SECRET, $previous, 1_800_000_000, $step - 1));
        self::assertNull(Totp::verify(self::RFC_SECRET, 'abcdef', 1_800_000_000));
        $spaced = substr($previous, 0, 3) . ' ' . substr($previous, 3);
        self::assertSame($step - 1, Totp::verify(self::RFC_SECRET, $spaced, 1_800_000_000));
    }

    public function testProvisioningUri(): void
    {
        self::assertSame(
            'otpauth://totp/Wolf%20Auth:jane%40example.com?secret=' . self::RFC_SECRET
            . '&issuer=Wolf%20Auth&algorithm=SHA1&digits=6&period=30',
            Totp::provisioningUri(self::RFC_SECRET, 'jane@example.com', 'Wolf Auth'),
        );
    }

    public function testCipherEncryptsWithRandomNonceAndRejectsAnotherKey(): void
    {
        $cipher = $this->container->get('auth.otp.cipher');
        $encrypted = $cipher->encrypt(self::RFC_SECRET);
        self::assertStringNotContainsString(self::RFC_SECRET, $encrypted);
        self::assertNotSame($encrypted, $cipher->encrypt(self::RFC_SECRET));
        self::assertSame(self::RFC_SECRET, $cipher->decrypt($encrypted));

        $other = new OtpSecretCipher(new Parameters(['auth' => ['otp' => ['encryption_key' => 'another-key']]]));
        $this->expectException(\RuntimeException::class);
        $other->decrypt($encrypted);
    }

    public function testCipherRequiresAKey(): void
    {
        $this->expectException(\RuntimeException::class);
        (new OtpSecretCipher(new Parameters([])))->encrypt('secret');
    }

    public function testEnableRequiresAValidCodeAndStoresTheSecretEncrypted(): void
    {
        $otp = $this->otp();
        self::assertNull($otp->enable('user-123', self::RFC_SECRET, '000000' === $this->code() ? '111111' : '000000'));
        self::assertFalse($otp->isEnabled('user-123'));

        $codes = $otp->enable('user-123', self::RFC_SECRET, $this->code());
        self::assertCount(OtpService::RECOVERY_CODE_COUNT, $codes);
        self::assertCount(OtpService::RECOVERY_CODE_COUNT, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/\A[a-z2-9]{5}-[a-z2-9]{5}\z/', $code);
        }
        self::assertTrue($otp->isEnabled('user-123'));
        self::assertSame(OtpService::RECOVERY_CODE_COUNT, $otp->remainingRecoveryCodes('user-123'));
        $row = $this->db->row('SELECT * FROM auth_user_otp');
        self::assertStringNotContainsString(self::RFC_SECRET, $row->secret);
        foreach ($this->db->rows('SELECT token FROM auth_user_token') as $token) {
            self::assertNotContains($token->token, array_map(fn ($c) => str_replace('-', '', $c), $codes));
        }
    }

    public function testEnrollmentCodeCannotBeReusedToSignIn(): void
    {
        $otp = $this->otp();
        $otp->enable('user-123', self::RFC_SECRET, $this->code());
        self::assertFalse($otp->verify('user-123', $this->code()));

        $this->now += Totp::PERIOD;
        self::assertTrue($otp->verify('user-123', $this->code()));
        self::assertFalse($otp->verify('user-123', $this->code()), 'A code is single use.');
    }

    public function testRecoveryCodesAreSingleUseAndRegenerationRevokesThem(): void
    {
        $otp = $this->otp();
        $codes = $otp->enable('user-123', self::RFC_SECRET, $this->code());

        self::assertTrue($otp->verify('user-123', strtoupper(str_replace('-', ' ', $codes[0]))));
        self::assertFalse($otp->verify('user-123', $codes[0]));
        self::assertSame(OtpService::RECOVERY_CODE_COUNT - 1, $otp->remainingRecoveryCodes('user-123'));

        $newCodes = $otp->regenerateRecoveryCodes('user-123');
        self::assertFalse($otp->verify('user-123', $codes[1]));
        self::assertTrue($otp->verify('user-123', $newCodes[1]));
    }

    public function testLocksAfterTooManyFailures(): void
    {
        $otp = $this->otp();
        $otp->enable('user-123', self::RFC_SECRET, $this->code());
        $this->now += Totp::PERIOD;
        $wrong = $this->code() === '000000' ? '111111' : '000000';
        for ($i = 0; $i < OtpService::MAX_FAILED_ATTEMPTS; $i++) {
            self::assertFalse($otp->isLocked('user-123'));
            self::assertFalse($otp->verify('user-123', $wrong));
        }
        self::assertTrue($otp->isLocked('user-123'));
        self::assertFalse($otp->verify('user-123', $this->code()), 'Even a valid code is refused while locked.');

        $this->now += OtpService::LOCK_DURATION + 1;
        self::assertFalse($otp->isLocked('user-123'));
        self::assertTrue($otp->verify('user-123', $this->code()));
    }

    public function testDisableRemovesSecretAndRecoveryCodes(): void
    {
        $otp = $this->otp();
        $otp->enable('user-123', self::RFC_SECRET, $this->code());
        $otp->disable('user-123');
        self::assertFalse($otp->isEnabled('user-123'));
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_user_token'));
    }

    public function testQrCodeIsAnInlineSvg(): void
    {
        $svg = $this->otp()->qrCodeSvg(self::RFC_SECRET, 'jane@example.com');
        self::assertStringStartsWith('<svg', $svg);
    }

    public function testSignInWithoutOtpLogsInDirectly(): void
    {
        $response = $this->signIn();
        self::assertSame('/', $response->headers->get('Location'));
        self::assertSame('user-123', $this->authData['user_id']);
    }

    public function testSignInWithOtpRequiresTheCode(): void
    {
        $this->otp()->enable('user-123', self::RFC_SECRET, $this->code());
        $this->now += Totp::PERIOD;
        $this->sessionData['pending_authorize'] = '/oidc/authorize?client_id=club';

        $response = $this->signIn();
        self::assertSame('/signin/otp', $response->headers->get('Location'));
        self::assertArrayNotHasKey('user_id', $this->authData, 'The password alone does not sign in.');

        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/signin/otp'];
        $_POST = [];
        $form = $this->signController()->otpAction(Request::fromGlobals());
        self::assertSame(200, $this->responseStatus($form));
        self::assertStringContainsString('one-time-code', $this->body($form));

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'code' => '000000' === $this->code() ? '111111' : '000000'];
        $this->signController()->otpAction(Request::fromGlobals());
        self::assertArrayNotHasKey('user_id', $this->authData);

        $_POST['code'] = $this->code();
        $response = $this->signController()->otpAction(Request::fromGlobals());
        self::assertSame('/oidc/authorize?client_id=club', $response->headers->get('Location'));
        self::assertSame('user-123', $this->authData['user_id']);
        self::assertSame(['mfa' => 'otp'], $this->authData['login_data']);
        self::assertArrayNotHasKey('otp_pending', $this->sessionData);
    }

    public function testSignInWithOtpTakesOneInputPerDigit(): void
    {
        $this->otp()->enable('user-123', self::RFC_SECRET, $this->code());
        $this->now += Totp::PERIOD;
        $this->signIn();

        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/signin/otp'];
        $_POST = [];
        $body = $this->body($this->signController()->otpAction(Request::fromGlobals()));
        self::assertSame(Totp::DIGITS, substr_count($body, 'name="code[]"'));
        self::assertStringContainsString('name="recovery_code"', $body);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'code' => str_split($this->code())];
        $this->signController()->otpAction(Request::fromGlobals());
        self::assertSame('user-123', $this->authData['user_id']);
    }

    public function testSignInWithOtpTakesARecoveryCodeOverEmptyDigits(): void
    {
        $codes = $this->otp()->enable('user-123', self::RFC_SECRET, $this->code());
        $this->signIn();

        $_SERVER = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/signin/otp'];
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'code' => ['', '', '', '', '', ''], 'recovery_code' => $codes[0]];
        $this->signController()->otpAction(Request::fromGlobals());
        self::assertSame('user-123', $this->authData['user_id'] ?? null);
    }

    public function testSubmittedCode(): void
    {
        self::assertSame('123456', OtpService::submittedCode(['1', '2', '3', '4', '5', '6']));
        self::assertSame('123456', OtpService::submittedCode('123456', ' '));
        self::assertSame('abcde-fghjk', OtpService::submittedCode(['1', '2'], 'abcde-fghjk'));
        self::assertSame('12', OtpService::submittedCode(['1', ['x'], '2']));
        self::assertSame('', OtpService::submittedCode(null));
    }

    public function testOtpStepWithoutOrWithExpiredPasswordStepGoesBackToSignIn(): void
    {
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/signin/otp'];
        $response = $this->signController()->otpAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));

        $this->sessionData['otp_pending'] = ['user_id' => 'user-123', 'expires_at' => time() - 1];
        $response = $this->signController()->otpAction(Request::fromGlobals());
        self::assertSame('/signin', $response->headers->get('Location'));
        self::assertArrayNotHasKey('otp_pending', $this->sessionData);
    }

    public function testProfileEnrollmentFlow(): void
    {
        $this->authData['user_id'] = 'user-123';
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/profile/otp'];
        $page = $this->profileController()->otpAction(Request::fromGlobals());
        self::assertSame('no-store', $page->headers->get('Cache-Control'));

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'action' => 'start'];
        $page = $this->profileController()->otpAction(Request::fromGlobals());
        $secret = $this->sessionData['otp_setup_secret'];
        self::assertStringContainsString('<svg', $this->body($page));
        self::assertSame(Totp::DIGITS, substr_count($this->body($page), 'name="code[]"'));

        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'action' => 'confirm', 'code' => str_split(Totp::code($secret, Totp::timeStep($this->now)))];
        $page = $this->profileController()->otpAction(Request::fromGlobals());
        self::assertSame(200, $this->responseStatus($page));
        self::assertTrue($this->otp()->isEnabled('user-123'));
        self::assertArrayNotHasKey('otp_setup_secret', $this->sessionData);

        $this->now += Totp::PERIOD;
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'action' => 'disable', 'password' => 'wrong-password', 'code' => Totp::code($secret, Totp::timeStep($this->now))];
        self::assertSame(400, $this->responseStatus($this->profileController()->otpAction(Request::fromGlobals())));
        self::assertTrue($this->otp()->isEnabled('user-123'));

        $_POST['password'] = 'secret-password';
        self::assertSame(200, $this->responseStatus($this->profileController()->otpAction(Request::fromGlobals())));
        self::assertFalse($this->otp()->isEnabled('user-123'));
    }

    private function otp(): OtpService
    {
        return $this->container->get('auth.otp');
    }

    private function code(): string
    {
        return Totp::code(self::RFC_SECRET, Totp::timeStep($this->now));
    }

    private function signIn(): Response
    {
        $controller = $this->signController();
        $controller->signinAction(Request::fromGlobals());
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $this->sessionData['csrf_token'], 'email' => 'jane@example.com', 'password' => 'secret-password'];

        return $controller->signinAction(Request::fromGlobals());
    }

    private function signController(): SignController
    {
        $controller = new SignController();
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
