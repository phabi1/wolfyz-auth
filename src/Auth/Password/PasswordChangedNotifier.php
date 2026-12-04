<?php

namespace App\Auth\Password;

use App\Auth\Email\ClubContact;
use App\Core\Mail\Mailer;

/**
 * Tells the user by email that their password was changed, so that they
 * notice if someone else did it, with a reset link and the club's contact
 * address (also as Reply-To). Best effort: a delivery failure is logged
 * and never undoes the change.
 */
class PasswordChangedNotifier
{
    private const TIMEZONE = 'Europe/Paris';

    public function __construct(
        private readonly Mailer $mailer,
        private readonly string $baseUrl,
        private readonly ?ClubContact $contact = null,
    ) {
    }

    /** @return bool whether the email was sent */
    public function notify(string $email, ?\DateTimeImmutable $changedAt = null): bool
    {
        if (!$this->mailer->isConfigured()) {
            error_log('Password change alert not sent: the mailer is not configured.');
            return false;
        }
        $changedAt = ($changedAt ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(self::TIMEZONE));
        try {
            $sent = $this->mailer->sendMail($email, 'auth/password/changed', [
                'email' => $email,
                'date' => $changedAt->format('d/m/Y'),
                'time' => $changedAt->format('H:i'),
                'resetUrl' => rtrim($this->baseUrl, '/') . '/auth/password/forgot',
                'contactEmail' => $this->contact?->email(),
            ], $this->contact?->replyToOptions() ?? []);
        } catch (\Throwable $exception) {
            error_log(sprintf('Password change alert not sent: %s', $exception->getMessage()));
            return false;
        }
        if (!$sent) {
            error_log('Password change alert not sent.');
        }

        return $sent;
    }
}
