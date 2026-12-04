<?php

namespace App\Auth\Controller;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Mvc\Controller\AbstractController;

class EmailController extends AbstractController
{
    /**
     * Target of the link in the verification email. Works signed out too:
     * the link may be opened on another device.
     */
    public function verifyAction(Request $request): Response
    {
        if (!in_array($request->method, ['GET', 'HEAD'], true)) {
            return new Response('', 405, ['Allow' => 'GET']);
        }
        $token = $request->query->get('token');
        $verified = is_string($token) && $this->getService('auth.email-verification')->verify($token) !== null;

        $html = $this->getService('view')->render('auth/email-verified', [
            'verified' => $verified,
            'loggedIn' => $this->getService('auth.authentication')->isLoggedIn(),
        ]);

        // The URL carries the token: never cache the page nor leak it through Referer.
        return new Response($html, $verified ? 200 : 400, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
