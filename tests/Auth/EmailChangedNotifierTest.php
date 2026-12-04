<?php

namespace App\Tests\Auth;

use App\Auth\Email\EmailChangedNotifier;
use App\Core\Di\Container;
use App\Core\Mail\Mailer;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EmailChangedNotifierTest extends TestCase
{
    private Mailer&MockObject $mailer;
    private EmailChangedNotifier $notifier;

    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 2));
        }
        if (!defined('APP_ENV')) {
            define('APP_ENV', 'development');
        }
        $this->mailer = $this->createMock(Mailer::class);
        $this->notifier = new EmailChangedNotifier($this->mailer);
    }

    public function testSendsTheNoticeToTheFormerAddress(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->expects(self::once())->method('sendMail')->with('old@example.com', 'auth/email/changed', [
            'formerEmail' => 'old@example.com',
            'newEmail' => 'new@example.com',
            'date' => '04/12/2026',
            'time' => '10:30',
        ])->willReturn(true);

        self::assertTrue($this->notifier->notify('old@example.com', 'new@example.com', new \DateTimeImmutable('2026-12-04 09:30:00 UTC')));
    }

    public function testDoesNothingWithoutAConfiguredMailer(): void
    {
        $this->mailer->method('isConfigured')->willReturn(false);
        $this->mailer->expects(self::never())->method('sendMail');

        self::assertFalse($this->silenced(fn () => $this->notifier->notify('old@example.com', 'new@example.com')));
    }

    public function testDeliveryFailuresAreNotThrown(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->method('sendMail')->willThrowException(new MailException('SMTP down'));

        self::assertFalse($this->silenced(fn () => $this->notifier->notify('old@example.com', 'new@example.com')));
    }

    public function testTemplatesRenderInFrenchWithoutAResetLink(): void
    {
        $view = (new Container(require APP_DIR . '/config/services/core.php'))->get('view');
        $variables = ['formerEmail' => 'old@example.com', 'newEmail' => 'new+<b>@example.com', 'date' => '04/12/2026', 'time' => '10:30'];

        self::assertSame("L'adresse e-mail de votre compte a été modifiée", trim($view->render('mails/auth/email/changed.subject', $variables)));
        $html = $view->render('mails/auth/email/changed.html', $variables);
        self::assertStringContainsString('changée de old@example.com en new+&lt;b&gt;@example.com le 04/12/2026 à 10:30', $html);
        self::assertStringContainsString('contactez le club sans attendre', $html);
        // A reset link would be sent to the new address, possibly the attacker's.
        self::assertStringNotContainsString('password', $html);
        $text = $view->render('mails/auth/email/changed.text', $variables);
        self::assertStringContainsString('Cette adresse ne recevra plus les e-mails de votre compte.', $text);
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
