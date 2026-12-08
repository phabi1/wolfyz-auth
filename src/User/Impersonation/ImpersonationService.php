<?php

namespace App\User\Impersonation;

use App\Core\Db\Db;
use App\Core\Entity\EntityManager;
use App\Core\Entity\EntityRepositoryInterface;
use App\Oidc\PostLogoutRedirect;
use App\User\Exception\UserNotFoundException;
use App\User\Exception\UserOperationForbiddenException;
use App\User\Exception\UserValidationException;
use App\User\Role\RoleService;

/**
 * Impersonation, like Keycloak's: an administrator (permission
 * "users.impersonate") signs in as another user.
 *
 * The club application asks for a ticket through the API (bearer token), then
 * sends the administrator's browser to /impersonate?ticket=...: only a
 * top-level navigation can change the auth server's session cookie. The ticket
 * is valid one minute, once, and only in a browser signed in as the
 * administrator who asked for it.
 *
 * An administrator may not impersonate themselves, nor a user having a
 * permission they do not have (same rule as the user administration).
 */
class ImpersonationService
{
    /** Lifetime of a ticket, in seconds. */
    public const TICKET_TTL = 60;

    private readonly EntityRepositoryInterface $users;
    private readonly EntityRepositoryInterface $tickets;
    private readonly Db $db;

    public function __construct(
        EntityManager $entityManager,
        private readonly RoleService $roles,
        private readonly PostLogoutRedirect $redirects,
        private readonly string $baseUrl = '',
    ) {
        $this->users = $entityManager->getRepository('user');
        $this->tickets = $entityManager->getRepository('auth-impersonation-ticket');
        $this->db = $entityManager->getDb();
    }

    /**
     * @param string $redirectUri where the browser goes once the impersonation
     *                            started: a registered redirect URI of $clientId
     * @return string URL of the auth server that starts the impersonation
     * @throws UserNotFoundException|UserOperationForbiddenException|UserValidationException
     */
    public function createTicket(string $actorId, string $targetId, string $clientId, string $redirectUri): string
    {
        $this->assertCanImpersonate($actorId, $targetId);
        if ($this->redirects->resolve($redirectUri, $clientId) === null) {
            throw new UserValidationException([
                'redirect_uri' => 'The redirect URI is not registered for this client.',
            ]);
        }

        $this->deleteExpiredTickets();
        $token = bin2hex(random_bytes(32));
        $this->tickets->insert([
            'id' => bin2hex(random_bytes(16)),
            'token' => hash('sha256', $token),
            'actor_id' => $actorId,
            'target_id' => $targetId,
            'redirect_uri' => $redirectUri,
            'expires_at' => time() + self::TICKET_TTL,
        ]);

        return rtrim($this->baseUrl, '/') . '/impersonate?ticket=' . $token;
    }

    /**
     * Uses a ticket: it never works twice.
     *
     * @return array{actor_id: string, target_id: string, redirect_uri: string}|null
     *         null when unknown, used or expired
     */
    public function consumeTicket(string $token): ?array
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/', $token)) {
            return null;
        }
        $ticket = $this->tickets->findOne(['token' => ['eq' => hash('sha256', $token)]]);
        if ($ticket === null) {
            return null;
        }
        // The conditional delete lets a single request use the ticket.
        $deleted = $this->db->delete($this->ticketTable(), $this->db->expr()->eq('id', $ticket->id));
        if ($deleted !== 1 || (int) $ticket->expires_at <= time()) {
            return null;
        }

        return [
            'actor_id' => (string) $ticket->actor_id,
            'target_id' => (string) $ticket->target_id,
            'redirect_uri' => (string) $ticket->redirect_uri,
        ];
    }

    /**
     * Checked when the ticket is created and again when it is used (the roles
     * may have changed meanwhile).
     *
     * @throws UserNotFoundException|UserOperationForbiddenException
     */
    public function assertCanImpersonate(string $actorId, string $targetId): void
    {
        if ($actorId === $targetId) {
            throw new UserOperationForbiddenException('You cannot impersonate yourself.');
        }
        if ($this->users->findById($targetId) === null) {
            throw new UserNotFoundException($targetId);
        }
        $missing = array_diff($this->roles->userPermissions($targetId), $this->roles->userPermissions($actorId));
        if ($missing !== []) {
            throw new UserOperationForbiddenException('You cannot impersonate a user who has more permissions than you.');
        }
    }

    /**
     * Revokes the tokens issued to the applications during an impersonation,
     * once it ends: they must not outlive it.
     */
    public function revokeTokens(string $actorId, string $targetId): void
    {
        $issued = $this->db->expr()->and([
            $this->db->expr()->eq('user_id', $targetId),
            $this->db->expr()->eq('impersonator_id', $actorId),
        ]);
        $this->db->update(
            'auth_oauth_refresh_token',
            ['revoked' => 1],
            $this->db->expr()->in(
                'access_token_id',
                $this->db->createQuery()->select('id')->from('auth_oauth_access_token')->where($issued),
            ),
        );
        $this->db->update('auth_oauth_access_token', ['revoked' => 1], $issued);
        $this->db->update('auth_oauth_auth_code', ['revoked' => 1], $issued);
    }

    private function deleteExpiredTickets(): void
    {
        $this->db->delete($this->ticketTable(), $this->db->expr()->lte('expires_at', date('Y-m-d H:i:s')));
    }

    private function ticketTable(): string
    {
        return $this->tickets->getDefinition()->getTable();
    }
}
