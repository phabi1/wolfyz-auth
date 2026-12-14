<?php

namespace App\Tests\Core\Mail;

use App\Core\Config\Parameters;
use App\Core\Mail\Mailer;
use App\Core\Mvc\View\View;
use PHPUnit\Framework\TestCase;

/** What bin/console mail:test relies on: the settings shown, password hidden, and the refusal when unconfigured. */
final class MailerTestCommandTest extends TestCase
{
    public function testDescribeHidesThePassword(): void
    {
        $settings = $this->mailer([
            'from' => ['email' => 'no-reply@example.com', 'name' => ''],
            'smtp' => ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'user', 'password' => 's3cret', 'encryption' => 'tls'],
        ])->describe();

        self::assertSame('smtp.example.com', $settings['host']);
        self::assertSame(587, $settings['port']);
        self::assertSame('Wolf Auth', $settings['from_name']);
        self::assertTrue($settings['password']);
        self::assertNotContains('s3cret', $settings);
    }

    public function testSendTestRefusesWhenNotConfigured(): void
    {
        $this->expectException(\PHPMailer\PHPMailer\Exception::class);

        $this->mailer(['from' => ['email' => ''], 'smtp' => ['host' => '', 'port' => 0]])
            ->sendTest('jane@example.com', 'Test', 'Test');
    }

    private function mailer(array $mail): Mailer
    {
        return new Mailer(
            $this->createMock(View::class),
            new Parameters(['mail' => $mail, 'app' => ['name' => 'Wolf Auth']]),
        );
    }
}
