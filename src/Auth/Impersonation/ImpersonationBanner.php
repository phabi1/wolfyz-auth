<?php

namespace App\Auth\Impersonation;

use App\Core\Di\Container;
use App\Core\Di\ContainerAwareInterface;

/**
 * $impersonation in the views: who is impersonated and by whom, or null.
 * The layout shows a banner with a link that stops the impersonation.
 *
 * The services are fetched only when a view is rendered: every view (emails
 * included) is built with this variable, often without a session or database.
 */
final class ImpersonationBanner implements ContainerAwareInterface
{
    private ?Container $container = null;

    public function setContainer(Container $container): void
    {
        $this->container = $container;
    }

    /** @return array{user: string, impersonator: string}|null */
    public function __invoke(): ?array
    {
        if ($this->container === null) {
            return null;
        }
        try {
            $identity = $this->container->get('auth.authentication')->getIdentity();
            if (!$identity->isImpersonated()) {
                return null;
            }
            $users = $this->container->get('entity.manager')->getRepository('user');

            return [
                'user' => $this->label($users->findById($identity->getId()), $identity->getId()),
                'impersonator' => $this->label(
                    $users->findById((string) $identity->getImpersonatorId()),
                    (string) $identity->getImpersonatorId(),
                ),
            ];
        } catch (\Throwable) {
            // No session (e.g. an email rendered by a command).
            return null;
        }
    }

    private function label(?\stdClass $user, string $id): string
    {
        if ($user === null) {
            return $id;
        }
        $name = trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? ''));

        return $name !== '' ? $name . ' (' . $user->email . ')' : (string) $user->email;
    }
}
