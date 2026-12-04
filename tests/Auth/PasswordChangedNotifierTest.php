<?php

namespace App\Tests\Auth;

use App\Auth\Email\ClubContact;
use App\Auth\Password\PasswordChangedNotifier;
use App\Core\Config\Parameters;
use App\Core\Di\Container;
use App\Core\Session\Session;
use App\Core\Mail\Mailer;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PasswordChangedNotifierTest extends TestCase
{
    private Mailer&MockObject $mailer;
    private PasswordChangedNotifier $notifier;

    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 2));
        }
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->mailer = $this->createMock(Mailer::class);
        $this->notifier = new PasswordChangedNotifier(
            $this->mailer,
            'https://auth.example.com/',
            new ClubContact(new Parameters(['contact' => ['email' => 'contact@club.example']])),
        );
    }

    public function testSendsTheAlertWithTheParisTimeAndAResetLink(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->expects(self::once())->method('sendMail')->with('jane@example.com', 'auth/password/changed', [
            'email' => 'jane@example.com',
            'date' => '04/12/2026',
            'time' => '10:30',
            'resetUrl' => 'https://auth.example.com/auth/password/forgot',
            'contactEmail' => 'contact@club.example',
        ], ['reply_to' => ['email' => 'contact@club.example']])->willReturn(true);

        self::assertTrue($this->notifier->notify('jane@example.com', new \DateTimeImmutable('2026-12-04 09:30:00 UTC')));
    }

    public function testDoesNothingWithoutAConfiguredMailer(): void
    {
        $this->mailer->method('isConfigured')->willReturn(false);
        $this->mailer->expects(self::never())->method('sendMail');

        self::assertFalse($this->silenced(fn () => $this->notifier->notify('jane@example.com')));
    }

    public function testDeliveryFailuresAreNotThrown(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->method('sendMail')->willThrowException(new MailException('SMTP down'));

        self::assertFalse($this->silenced(fn () => $this->notifier->notify('jane@example.com')));
    }

    public function testTemplatesRenderInFrench(): void
    {
        $container = new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'parameters' => ['factory' => fn () => new Parameters()],
                'session' => ['factory' => fn () => $this->createMock(Session::class)],
            ],
        ));
        $view = $container->get('view');
        $variables = [
            'email' => 'jane+<b>@example.com', 'date' => '04/12/2026', 'time' => '10:30',
            'resetUrl' => 'https://auth.example.com/auth/password/forgot',
            'contactEmail' => 'contact@club.example',
        ];

        self::assertSame('Votre mot de passe Wolf Auth a été modifié', trim($view->render('mails/auth/password/changed.subject', $variables)));
        $html = $view->render('mails/auth/password/changed.html', $variables);
        self::assertStringContainsString('jane+&lt;b&gt;@example.com a été modifié le 04/12/2026 à 10:30', $html);
        self::assertStringContainsString('href="https://auth.example.com/auth/password/forgot"', $html);
        $text = $view->render('mails/auth/password/changed.text', $variables);
        self::assertStringContainsString('réinitialisez votre mot de passe sans attendre', $text);
        self::assertStringContainsString('https://auth.example.com/auth/password/forgot', $text);
        self::assertStringContainsString("Si vous avez besoin d'aide, contactez le club à contact@club.example.", $text);
        self::assertStringContainsString('à <a href="mailto:contact@club.example">contact@club.example</a>.', $html);

        $withoutContact = ['contactEmail' => null] + $variables;
        self::assertStringNotContainsString('contactez le club', $view->render('mails/auth/password/changed.text', $withoutContact));
        self::assertStringNotContainsString('mailto', $view->render('mails/auth/password/changed.html', $withoutContact));
    }

    /** Runs $callback without letting error_log() write to the test output. */
    private function silenced(callable $callback): mixed
    {
        $previous = ini_set('error_log', '/dev/null');
        try {
            return $callback();
        } finally {
            ini_set('error_log', (string) $previous);
        }
    }
}
