<?php

namespace App\Auth\Email;

use App\Core\Config\Parameters;
use App\Core\Mail\Mailer;

/**
 * Tells the former address that the account's email was changed, so that
 * its owner notices a takeover. The email does not offer a password reset:
 * the reset link would go to the new address; it gives the club's contact
 * address instead (contact.email, else mail.from.email), also as Reply-To.
 * Best effort: a delivery failure is logged and never undoes the change.
 */
class EmailChangedNotifier
{
    private const TIMEZONE = 'Europe/Paris';

    private ?string $contactEmail;

    public function __construct(private readonly Mailer $mailer, Parameters $parameters)
    {
        $contact = (string) ($parameters->get('contact.email') ?: $parameters->get('mail.from.email'));
        $this->contactEmail = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false ? $contact : null;
    }

    /** @return bool whether the email was sent */
    public function notify(string $formerEmail, string $newEmail, ?\DateTimeImmutable $changedAt = null): bool
    {
        if (!$this->mailer->isConfigured()) {
            error_log('Email change notice not sent: the mailer is not configured.');
            return false;
        }
        $changedAt = ($changedAt ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(self::TIMEZONE));
        try {
            $sent = $this->mailer->sendMail($formerEmail, 'auth/email/changed', [
                'formerEmail' => $formerEmail,
                'newEmail' => $newEmail,
                'date' => $changedAt->format('d/m/Y'),
                'time' => $changedAt->format('H:i'),
                'contactEmail' => $this->contactEmail,
            ], $this->contactEmail === null ? [] : ['reply_to' => ['email' => $this->contactEmail]]);
        } catch (\Throwable $exception) {
            error_log(sprintf('Email change notice not sent: %s', $exception->getMessage()));
            return false;
        }
        if (!$sent) {
            error_log('Email change notice not sent.');
        }

        return $sent;
    }
}
