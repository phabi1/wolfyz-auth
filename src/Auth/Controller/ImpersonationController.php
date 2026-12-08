<?php

namespace App\Auth\Controller;

use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Mvc\Controller\AbstractController;
use App\User\Exception\UserNotFoundException;
use App\User\Exception\UserOperationForbiddenException;

/**
 * Starts and stops an impersonation in the browser (see
 * App\User\Impersonation\ImpersonationService for the ticket).
 *
 *   GET /impersonate?ticket=...                      the administrator continues as the user
 *   GET /impersonate/stop?client_id=&redirect_uri=   back to the administrator's own session
 */
class ImpersonationController extends AbstractController
{
    public function startAction(Request $request): Response
    {
        if (!in_array($request->method, ['GET', 'HEAD'], true)) {
            return new Response('', 405, ['Allow' => 'GET']);
        }
        $authentication = $this->getService('auth.authentication');
        if (!$authentication->isLoggedIn()) {
            // The ticket is kept for after the sign-in (it is valid one minute).
            $ticket = $request->query->get('ticket');
            $this->getService('session')->set(
                'pending_authorize',
                $this->getService('route.generator')->generate('auth-impersonate')
                    . (is_string($ticket) ? '?' . http_build_query(['ticket' => $ticket]) : ''),
            );

            return $this->redirectToRoute('auth-signin');
        }

        $ticket = $request->query->get('ticket');
        $ticket = $this->getService('user.impersonation')->consumeTicket(is_string($ticket) ? $ticket : '');
        if ($ticket === null) {
            return $this->error('This impersonation link is invalid or has expired.', 400);
        }

        $identity = $authentication->getIdentity();
        if ($identity->isImpersonated()) {
            return $this->error('You are already signed in as another user. Stop that impersonation first.', 409);
        }
        if ($identity->getId() !== $ticket['actor_id']) {
            return $this->error('This impersonation link was created by another administrator.', 403);
        }
        try {
            // The roles may have changed since the ticket was created.
            $this->getService('user.impersonation')->assertCanImpersonate($ticket['actor_id'], $ticket['target_id']);
        } catch (UserNotFoundException | UserOperationForbiddenException) {
            return $this->error('You cannot sign in as this user.', 403);
        }

        $authentication->startImpersonation($ticket['target_id']);
        $this->getService('watchdog')->info('Impersonation started', [
            'impersonator_id' => $ticket['actor_id'],
            'user_id' => $ticket['target_id'],
        ]);

        return new RedirectResponse($ticket['redirect_uri']);
    }

    public function stopAction(Request $request): Response
    {
        if (!in_array($request->method, ['GET', 'HEAD'], true)) {
            return new Response('', 405, ['Allow' => 'GET']);
        }
        $stopped = $this->getService('auth.authentication')->stopImpersonation();
        if ($stopped !== null) {
            $this->getService('user.impersonation')->revokeTokens($stopped['impersonator_id'], $stopped['user_id']);
            $this->getService('watchdog')->info('Impersonation stopped', $stopped);
        }

        $query = $request->query;
        $redirectUri = $query->get('redirect_uri');
        $clientId = $query->get('client_id');
        $redirect = $this->getService('oidc.post-logout-redirect')->resolve(
            is_string($redirectUri) ? $redirectUri : null,
            is_string($clientId) ? $clientId : null,
        );

        return new RedirectResponse($redirect ?? $this->getService('route.generator')->generate('user-profile'));
    }

    private function error(string $message, int $status): Response
    {
        return new Response(
            $this->getService('view')->render('auth/impersonation-error', ['message' => $this->translate($message)]),
            $status,
            ['Cache-Control' => 'no-store'],
        );
    }
}
