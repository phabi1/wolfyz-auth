<?php

namespace App\Tests\Auth;

use App\Auth\Exception\EmailAlreadyExistsException;
use App\Auth\Exception\InvalidRegistrationException;
use App\Core\Db\Db;
use App\Core\Db\Handler\PdoHandler;
use App\Core\Di\Container;
use App\Core\Entity\EntityDefinition;
use App\Core\UseCase\UseCaseBus;
use App\Core\Config\Parameters;
use App\Core\Mail\Mailer;
use PHPUnit\Framework\MockObject\MockObject;
use App\Core\Session\Session;
use App\User\Password\PasswordEncoder;
use PHPUnit\Framework\TestCase;

class RegisterUserTest extends TestCase
{
    private Db $db;
    private UseCaseBus $bus;
    private Mailer&MockObject $mailer;

    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 2));
        }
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
        $handler->execute('CREATE TABLE auth_user_provider (
            user_id TEXT, auth_provider_id TEXT, value TEXT, PRIMARY KEY (user_id, auth_provider_id)
        )');
        $this->db = new Db($handler);
        $definitions = new EntityDefinition();
        foreach (array_merge(
            require APP_DIR . '/config/entities/user.php',
            require APP_DIR . '/config/entities/auth.php',
        ) as $name => $definition) {
            $definitions->register($name, $definition);
        }
        $this->mailer = $this->createMock(Mailer::class);
        $session = $this->createMock(Session::class);
        $container = new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/user.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'db' => ['factory' => fn () => $this->db],
                'entity.definition' => ['factory' => fn () => $definitions],
                'session' => ['factory' => fn () => $session],
                // Never the real mailer: with the development configuration it would send.
                'mailer' => ['factory' => fn () => $this->mailer],
                'parameters' => ['factory' => fn () => new Parameters(['base_url' => 'https://auth.example.com'])],
            ],
        ));
        $this->bus = $container->get('use-case-bus');
    }

    private function register(array $overrides = []): \stdClass
    {
        return $this->bus->execute('auth.register-user', array_merge([
            'email' => ' jane@example.com ',
            'password' => 'secret-password',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
        ], $overrides));
    }

    public function testRegistersUserWithHashedPasswordAndLocalProvider(): void
    {
        $user = $this->register();

        self::assertNotEmpty($user->id);
        self::assertSame('jane@example.com', $user->email);
        self::assertSame('Jane Doe', $user->name);
        self::assertSame('Jane', $user->firstname);
        self::assertSame('Doe', $user->lastname);
        self::assertTrue((new PasswordEncoder())->verify('secret-password', $user->password_hash));

        $provider = $this->db->row('SELECT * FROM auth_user_provider');
        self::assertSame($user->id, $provider->user_id);
        self::assertSame('local', $provider->auth_provider_id);
        self::assertSame('jane@example.com', $provider->value);
    }

    public function testSendsTheVerificationLink(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->expects(self::once())->method('sendMail')
            ->with('jane@example.com', 'auth/email/verify', self::callback(
                fn (array $variables) => str_starts_with($variables['url'], 'https://auth.example.com/auth/email/verify?token='),
            ))->willReturn(true);

        $user = $this->register();
        self::assertFalse((bool) $user->email_verified);
    }

    public function testRegistersEvenIfTheLinkCannotBeSent(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->method('sendMail')->willThrowException(new \PHPMailer\PHPMailer\Exception('SMTP down'));

        $previous = ini_set('error_log', '/dev/null');
        try {
            $user = $this->register();
        } finally {
            ini_set('error_log', (string) $previous);
        }
        self::assertSame('jane@example.com', $user->email);
    }

    public function testRejectsDuplicateEmail(): void
    {
        $this->register();

        $this->expectException(EmailAlreadyExistsException::class);
        $this->register(['firstname' => 'Other']);
    }

    public function testRejectsInvalidInput(): void
    {
        foreach ([['email' => 'nope'], ['password' => 'short'], ['firstname' => ' ']] as $overrides) {
            try {
                $this->register($overrides);
                self::fail('Expected InvalidRegistrationException for ' . json_encode($overrides));
            } catch (InvalidRegistrationException) {
                self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_user'));
            }
        }
    }
}
