<?php

namespace App\Core\Mail\Command;

use App\Core\Command\CommandInterface;
use App\Core\Command\Input;
use App\Core\Mail\Mailer;

/**
 * Sends a test email and prints the SMTP conversation, to find out why emails
 * do not leave the server: bin/console mail:test <email>
 */
class MailTestCommand implements CommandInterface
{
    public function __construct(private readonly Mailer $mailer)
    {
    }

    public function execute(Input $input): int
    {
        $to = trim((string) $input->arguments->get(0));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            fwrite(STDERR, "Usage: bin/console mail:test <email>\n");
            return 1;
        }

        fwrite(STDOUT, "Settings (mail.from, mail.smtp):\n");
        foreach ($this->mailer->describe() as $name => $value) {
            if (is_bool($value)) {
                $value = $value ? 'set' : 'empty';
            } elseif ($value === '' || $value === 0) {
                $value = '(empty)';
            }
            fwrite(STDOUT, sprintf("  %-11s %s\n", $name, $value));
        }
        if (!$this->mailer->isConfigured()) {
            fwrite(STDERR, "\nNot configured: mail.from.email must be a valid address, mail.smtp.host and mail.smtp.port must be set.\n");
            return 1;
        }

        fwrite(STDOUT, "\nSMTP conversation:\n");
        try {
            $sent = $this->mailer->sendTest(
                $to,
                'Test email',
                sprintf("Test email sent by bin/console mail:test on %s.\n", date('Y-m-d H:i:s')),
                static function (string $line): void {
                    fwrite(STDOUT, '  ' . $line . "\n");
                },
            );
        } catch (\Throwable $exception) {
            fwrite(STDERR, sprintf("\nNot sent: %s\n", $exception->getMessage()));
            return 1;
        }
        if (!$sent) {
            fwrite(STDERR, "\nNot sent.\n");
            return 1;
        }
        fwrite(STDOUT, "\nSent to {$to}: check the inbox (and the spam folder).\n");

        return 0;
    }

    public static function getName(): string
    {
        return 'mail:test';
    }

    public static function getDescription(): string
    {
        return 'Send a test email and show the SMTP conversation';
    }

    /** @return array<string, string> */
    public static function getArguments(): array
    {
        return ['email' => 'Recipient of the test email'];
    }

    /** @return array<string, string> */
    public static function getOptions(): array
    {
        return [];
    }
}
