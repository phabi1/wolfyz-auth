<?php

namespace App\Auth\Authentication;

use App\Auth\Session\AuthBag;
use App\Core\Entity\EntityManager;
use App\Core\Session\Session;
use App\User\Repository\UserRepositoryInterface;
use App\User\Password\PasswordEncoder;

class AuthenticationService
{
    /** Key of the auth session bag keeping the administrator's sign-in during an impersonation. */
    private const IMPERSONATOR = 'impersonator';

    private readonly UserRepositoryInterface $userRepository;
    private readonly PasswordEncoder $passwordEncoder;
    private Identity $identity;
    private Session $session;

    private $loaded = false;

    public function __construct(
        EntityManager $entityManager,
        PasswordEncoder $passwordEncoder,
        Session $session
    ) {
        $userRepository = $entityManager->getRepository('user');
        if ($userRepository instanceof UserRepositoryInterface) {
            $this->userRepository = $userRepository;
        } else {
            throw new \RuntimeException('User repository must implement UserRepositoryInterface.');
        }
        $this->passwordEncoder = $passwordEncoder;
        $this->session = $session;
    }

    public function isLoggedIn(): bool
    {
        if (!$this->loaded) {
            $this->getIdentity();
        }
        return $this->identity->getId() !==  '';
    }

    public function getIdentity(): Identity
    {
        if (!$this->loaded) {
            $this->identity = $this->identityFromBag();
            $this->loaded = true;
        }

        return $this->identity;
    }

    public function validate(string $email, string $password): AuthenticationResult
    {
        $user = $this->userRepository->findByEmail($email);
        if (!$user) {
            return new AuthenticationResult(false, null, AuthenticationResult::ERROR_USER_NOT_FOUND);
        }

        if (!$this->passwordEncoder->verify($password, $user->password_hash)) {
            return new AuthenticationResult(false, null, AuthenticationResult::ERROR_INVALID_PASSWORD);
        }

        return new AuthenticationResult(true, $user);
    }

    /** Re-authentication of a signed-in user before a sensitive change. */
    public function verifyPassword(string $userId, string $password): bool
    {
        $user = $this->userRepository->findById($userId);

        return $user !== null && $user->password_hash !== null
            && $this->passwordEncoder->verify($password, $user->password_hash);
    }

    public function login(string $userId, $type = 'local', array $data = []): void
    {
        $authBag = $this->getAuthBag();
        $authBag->set('user_id', $userId);
        $authBag->set('login_type', $type);
        $authBag->set('login_data', $data);
        $this->identity = $this->identityFromBag();
        $this->loaded = true;
    }

    /** Ends the session, the impersonation included: nobody stays signed in. */
    public function logout(): void
    {
        $authBag = $this->getAuthBag();
        $authBag->remove('user_id');
        $authBag->remove('login_type');
        $authBag->remove('login_data');
        $authBag->remove(self::IMPERSONATOR);
        $this->identity = new Identity('');
        $this->loaded = true;
    }

    /**
     * The signed-in user (an administrator) continues as $targetId. Their own
     * sign-in is kept aside and restored by stopImpersonation().
     *
     * @throws \LogicException when nobody is signed in or an impersonation is already running
     */
    public function startImpersonation(string $targetId): void
    {
        $identity = $this->getIdentity();
        if ($identity->isGuest() || $identity->isImpersonated()) {
            throw new \LogicException('Impersonation requires a signed-in user who is not impersonating.');
        }
        $authBag = $this->getAuthBag();
        $authBag->set(self::IMPERSONATOR, [
            'user_id' => $identity->getId(),
            'login_type' => $authBag->get('login_type', 'local'),
            'login_data' => $authBag->get('login_data', []),
            'started_at' => time(),
        ]);
        $this->session->regenerate();
        $this->login($targetId, 'impersonation', ['impersonator_id' => $identity->getId()]);
    }

    /**
     * Restores the administrator's own sign-in.
     *
     * @return array{impersonator_id: string, user_id: string}|null the users
     *         involved, or null when no impersonation was running
     */
    public function stopImpersonation(): ?array
    {
        $authBag = $this->getAuthBag();
        $saved = $authBag->get(self::IMPERSONATOR);
        if (!is_array($saved) || !is_string($saved['user_id'] ?? null)) {
            return null;
        }
        $targetId = (string) $authBag->get('user_id', '');
        $authBag->remove(self::IMPERSONATOR);
        $this->session->regenerate();
        $this->login(
            $saved['user_id'],
            is_string($saved['login_type'] ?? null) ? $saved['login_type'] : 'local',
            is_array($saved['login_data'] ?? null) ? $saved['login_data'] : [],
        );

        return ['impersonator_id' => $saved['user_id'], 'user_id' => $targetId];
    }

    private function identityFromBag(): Identity
    {
        $authBag = $this->getAuthBag();
        $saved = $authBag->get(self::IMPERSONATOR);
        $impersonatorId = is_array($saved) && is_string($saved['user_id'] ?? null) ? $saved['user_id'] : null;

        return new Identity((string) $authBag->get('user_id', ''), $impersonatorId);
    }

    private function getAuthBag(): AuthBag
    {
        $bag = $this->session->getBag('auth');
        if (!$bag instanceof AuthBag) {
            throw new \LogicException('Session bag "auth" is not registered.');
        }
        return $bag;
    }
}
