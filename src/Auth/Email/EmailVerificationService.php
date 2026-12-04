<?php

namespace App\Auth\Email;

use App\Core\Entity\EntityManager;
use App\Core\Mail\Mailer;
use App\User\Repository\UserRepositoryInterface;
use App\User\Token\TokenService;

/**
 * Proves that a user receives mail at their address: a single-use link,
 * valid 24 hours, sets auth_user.email_verified.
 *
 * Sending a link revokes the previous ones, and so does an email change
 * (revokeLinks): a link only ever verifies the address it was sent to.
 */
class EmailVerificationService
{
    public const SUBJECT = 'email-verification';
    public const TTL = 86400;
    /** Seconds before another link can be sent to the same user. */
    public const RESEND_DELAY = 60;

    private UserRepositoryInterface $users;

    public function __construct(
        EntityManager $entityManager,
        private readonly TokenService $tokens,
        private readonly Mailer $mailer,
        private readonly string $baseUrl,
        private readonly ?ClubContact $contact = null,
    ) {
        $users = $entityManager->getRepository('user');
        if (!$users instanceof UserRepositoryInterface) {
            throw new \RuntimeException('User repository must implement UserRepositoryInterface.');
        }
        $this->users = $users;
    }

    /**
     * Emails a verification link to the user's current address.
     *
     * @return bool false if the email could not be sent (the link is then revoked)
     */
    public function sendLink(string $userId): bool
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            return false;
        }
        $this->revokeLinks($userId);
        if ($user->email_verified || !$this->mailer->isConfigured()) {
            return false;
        }
        $token = $this->tokens->generateToken($userId, self::SUBJECT, self::TTL);
        $url = rtrim($this->baseUrl, '/') . '/auth/email/verify?token=' . rawurlencode($token);
        try {
            $sent = $this->mailer->sendMail($user->email, 'auth/email/verify', [
                'email' => $user->email,
                'url' => $url,
                'contactEmail' => $this->contact?->email(),
            ], $this->contact?->replyToOptions() ?? []);
        } catch (\Throwable $exception) {
            error_log(sprintf('Email verification link not sent: %s', $exception->getMessage()));
            $sent = false;
        }
        if (!$sent) {
            $this->tokens->revokeToken($token);
        }

        return $sent;
    }

    /**
     * Whether a link was sent to the user less than RESEND_DELAY seconds ago.
     * Links expire TTL seconds after they are sent: a link expiring after
     * now + TTL - RESEND_DELAY is that recent.
     */
    public function sentRecently(string $userId): bool
    {
        return $this->tokens->hasUserToken($userId, self::SUBJECT, time() + self::TTL - self::RESEND_DELAY);
    }

    /** @return string|null the id of the user whose address is now verified */
    public function verify(string $token): ?string
    {
        $userId = $this->tokens->consumeToken($token, self::SUBJECT);
        if ($userId === null || $this->users->findById($userId) === null) {
            return null;
        }
        $this->users->update($userId, ['email_verified' => true]);

        return $userId;
    }

    /** To call when the address changes: links sent to the former one stop working. */
    public function revokeLinks(string $userId): void
    {
        $this->tokens->revokeUserTokens($userId, self::SUBJECT);
    }
}
