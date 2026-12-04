<?php

namespace App\Auth\Email;

use App\Core\Config\Parameters;

/**
 * The club address given in security emails: contact.email, else the
 * sender address mail.from.email; null when neither is a valid email.
 */
class ClubContact
{
    private ?string $email;

    public function __construct(Parameters $parameters)
    {
        $email = (string) ($parameters->get('contact.email') ?: $parameters->get('mail.from.email'));
        $this->email = filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    /** Mailer options making replies go to the club. */
    public function replyToOptions(): array
    {
        return $this->email === null ? [] : ['reply_to' => ['email' => $this->email]];
    }
}
