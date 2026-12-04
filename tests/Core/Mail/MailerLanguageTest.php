<?php

namespace App\Tests\Core\Mail;

use App\Core\Config\Parameters;
use App\Core\Di\Container;
use App\Core\Session\Session;
use App\Core\Mail\Mailer;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

/** The language of an email (text part included) is given by its Content-Language header. */
final class MailerLanguageTest extends TestCase
{
    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 3));
        }
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
    }

    public function testDefaultsToFrench(): void
    {
        self::assertSame('fr', $this->language($this->message([])));
    }

    public function testFollowsTheLanguageParameter(): void
    {
        self::assertSame('en', $this->language($this->message(['language' => 'en'])));
    }

    public function testFollowsTheCurrentLanguage(): void
    {
        self::assertSame('es', $this->language($this->message([], [], 'es')));
    }

    public function testTheLangOptionWins(): void
    {
        self::assertSame('de', $this->language($this->message(['language' => 'en'], ['lang' => 'de'])));
    }

    public function testTheHeaderIsInTheSentMessage(): void
    {
        $message = $this->message([]);
        $message->preSend();

        self::assertStringContainsString("Content-Language: fr\r\n", $message->getSentMIMEMessage());
    }

    private function message(array $parameters, array $options = [], ?string $current = null): PHPMailer
    {
        $parameters += ['mail' => [
            'from' => ['email' => 'no-reply@example.com', 'name' => 'Wolf Auth'],
            'smtp' => ['host' => 'smtp.example.com', 'port' => 587],
        ]];
        $container = new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'parameters' => ['factory' => fn () => new Parameters($parameters)],
                'session' => ['factory' => fn () => $this->session()],
            ],
        ));
        if ($current !== null) {
            $container->get('language')->set($current);
        }
        $mailer = $container->get('mailer');
        $create = new \ReflectionMethod(Mailer::class, 'createMessage');

        return $create->invoke($mailer, 'jane@example.com', 'Sujet', '<p>Bonjour</p>', 'Bonjour', $options);
    }

    private function language(PHPMailer $message): ?string
    {
        foreach ($message->getCustomHeaders() as [$name, $value]) {
            if ($name === 'Content-Language') {
                return $value;
            }
        }

        return null;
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
