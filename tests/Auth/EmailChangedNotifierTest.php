<?php

namespace App\Tests\Auth;

use App\Auth\Email\ClubContact;
use App\Auth\Email\EmailChangedNotifier;
use App\Core\Config\Parameters;
use App\Core\Di\Container;
use App\Core\Session\Session;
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
        $this->notifier = $this->notifier(['contact' => ['email' => 'contact@club.example'], 'mail' => ['from' => ['email' => 'noreply@club.example']]]);
    }

    public function testSendsTheNoticeToTheFormerAddressWithTheClubContact(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->expects(self::once())->method('sendMail')->with('old@example.com', 'auth/email/changed', [
            'formerEmail' => 'old@example.com',
            'newEmail' => 'new@example.com',
            'date' => '04/12/2026',
            'time' => '10:30',
            'contactEmail' => 'contact@club.example',
        ], ['reply_to' => ['email' => 'contact@club.example']])->willReturn(true);

        self::assertTrue($this->notifier->notify('old@example.com', 'new@example.com', new \DateTimeImmutable('2026-12-04 09:30:00 UTC')));
    }

    public function testTheContactFallsBackToTheSender(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->expects(self::once())->method('sendMail')
            ->with('old@example.com', 'auth/email/changed', self::callback(fn (array $v) => $v['contactEmail'] === 'noreply@club.example'), ['reply_to' => ['email' => 'noreply@club.example']])
            ->willReturn(true);

        $this->notifier(['contact' => ['email' => ''], 'mail' => ['from' => ['email' => 'noreply@club.example']]])
            ->notify('old@example.com', 'new@example.com');
    }

    public function testWithoutAValidContactNoReplyTo(): void
    {
        $this->mailer->method('isConfigured')->willReturn(true);
        $this->mailer->expects(self::once())->method('sendMail')
            ->with('old@example.com', 'auth/email/changed', self::callback(fn (array $v) => $v['contactEmail'] === null), [])
            ->willReturn(true);

        $this->notifier(['contact' => ['email' => 'not an email']])->notify('old@example.com', 'new@example.com');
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
        $view = (new Container(array_merge(
            require APP_DIR . '/config/services/core.php',
            require APP_DIR . '/config/services/auth.php',
            [
                'parameters' => ['factory' => fn () => new Parameters()],
                'session' => ['factory' => fn () => $this->createMock(Session::class)],
            ],
        )))->get('view');
        $variables = ['formerEmail' => 'old@example.com', 'newEmail' => 'new+<b>@example.com', 'date' => '04/12/2026', 'time' => '10:30', 'contactEmail' => 'contact@club.example'];

        self::assertSame("L'adresse e-mail de votre compte Wolf Auth a été modifiée", trim($view->render('mails/auth/email/changed.subject', $variables)));
        $html = $view->render('mails/auth/email/changed.html', $variables);
        self::assertStringContainsString('changée de old@example.com en new+&lt;b&gt;@example.com le 04/12/2026 à 10:30', $html);
        self::assertStringContainsString('contactez le club sans attendre à', $html);
        self::assertStringContainsString('à <a href="mailto:contact@club.example">contact@club.example</a>.', $html);
        // A reset link would be sent to the new address, possibly the attacker's.
        self::assertStringNotContainsString('password', $html);
        $text = $view->render('mails/auth/email/changed.text', $variables);
        self::assertStringContainsString('Cette adresse ne recevra plus les e-mails de votre compte.', $text);
        self::assertStringContainsString('contactez le club sans attendre à contact@club.example.', $text);

        $withoutContact = $view->render('mails/auth/email/changed.text', ['contactEmail' => null] + $variables);
        self::assertStringContainsString('contactez le club sans attendre.', $withoutContact);
        self::assertStringNotContainsString('mailto', $view->render('mails/auth/email/changed.html', ['contactEmail' => null] + $variables));
    }

    private function notifier(array $parameters): EmailChangedNotifier
    {
        return new EmailChangedNotifier($this->mailer, new ClubContact(new Parameters($parameters)));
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
