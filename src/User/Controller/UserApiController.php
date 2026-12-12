<?php

namespace App\User\Controller;

use App\Core\Http\JsonResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\User\Role\Permissions;

/**
 * REST API used by the club application to manage users ("users.manage").
 *
 *   GET    /api/users            list (page, size, sort, search)
 *   POST   /api/users            create
 *   GET    /api/users/{id}       read
 *   PUT    /api/users/{id}       partial update (PATCH is an alias)
 *   DELETE /api/users/{id}       delete
 *   POST   /api/users/{id}/impersonation  ticket to sign in as the user
 *          ("users.impersonate"; body: client_id, redirect_uri)
 *   GET    /api/coaches          users who can take the attendance of the
 *          lessons, to assign them to lessons ("membership.campaign.edit"
 *          or "users.manage"): id, names and email only
 */
class UserApiController extends AbstractUserApiController
{
    private const PERMISSION = [Permissions::USERS_MANAGE];
    private const IMPERSONATE = [Permissions::USERS_IMPERSONATE];
    private const COACHES = ['membership.campaign.edit', Permissions::USERS_MANAGE];

    public function collectionAction(Request $request): Response
    {
        $permissions = ['GET' => self::PERMISSION, 'POST' => self::PERMISSION];

        return $this->handle($request, $permissions, function (string $actorId) use ($request) {
            $users = $this->getService('user.admin');
            if ($request->method === 'GET') {
                return new JsonResponse($users->list($request->query->all()));
            }

            return new JsonResponse($users->create($request->body->all(), $actorId), 201);
        });
    }

    public function coachesAction(Request $request): Response
    {
        return $this->handle($request, ['GET' => self::COACHES], function () {
            $items = $this->getService('user.admin')->withPermission('membership.attendance.edit');

            return new JsonResponse(['items' => $items, 'total' => count($items)]);
        });
    }

    public function itemAction(Request $request): Response
    {
        $permissions = array_fill_keys(['GET', 'PUT', 'PATCH', 'DELETE'], self::PERMISSION);

        return $this->handle($request, $permissions, function (string $actorId) use ($request) {
            $users = $this->getService('user.admin');
            $id = (string) $request->attributes->get('id');

            if ($request->method === 'DELETE') {
                $users->delete($id, $actorId);

                return $this->noContent();
            }

            return new JsonResponse($request->method === 'GET'
                ? $users->get($id)
                : $users->update($id, $request->body->all(), $actorId));
        });
    }

    /**
     * Returns {"redirect": url}: the client sends the administrator's browser
     * there to start the impersonation (see ImpersonationService).
     */
    public function impersonationAction(Request $request): Response
    {
        return $this->handle($request, ['POST' => self::IMPERSONATE], function (string $actorId) use ($request) {
            $clientId = $request->body->get('client_id');
            $redirectUri = $request->body->get('redirect_uri');
            $redirect = $this->getService('user.impersonation')->createTicket(
                $actorId,
                (string) $request->attributes->get('id'),
                is_string($clientId) ? $clientId : '',
                is_string($redirectUri) ? $redirectUri : '',
            );

            return new JsonResponse(['redirect' => $redirect]);
        });
    }
}
