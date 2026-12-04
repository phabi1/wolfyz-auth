<?php

namespace App\User\Controller;

use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Mvc\Controller\AbstractController;

class ProfileController extends AbstractController
{
    /** Secret being enrolled, kept in the session until the user confirms a code. */
    private const OTP_SETUP_SECRET = 'otp_setup_secret';

    public function indexAction()
    {
        $authenticationService = $this->getService('auth.authentication');
        if (!$authenticationService->isLoggedIn()) {
            return new RedirectResponse('/signin');
        }
        $userId = $authenticationService->getIdentity()->getId();
        $user = $this->getService('entity.manager')->getRepository('user')->findById($userId);
        if ($user === null) {
            // Account deleted while signed in.
            $authenticationService->logout();

            return new RedirectResponse('/signin');
        }

        return $this->render('user/profile/index', [
            'user' => $user,
            'roles' => array_column($this->getService('user.roles')->rolesForUsers([$userId], true)[$userId] ?? [], 'label'),
            'otpEnabled' => $this->getService('auth.otp')->isEnabled($userId),
        ]);
    }

    /**
     * Two-factor authentication settings. POST "action":
     * start / cancel / confirm (enrollment), regenerate (recovery codes), disable.
     */
    public function otpAction(Request $request): Response
    {
        $authenticationService = $this->getService('auth.authentication');
        if (!$authenticationService->isLoggedIn()) {
            return new RedirectResponse('/signin');
        }
        if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
            return new Response('', 405, ['Allow' => 'GET, POST']);
        }

        $userId = $authenticationService->getIdentity()->getId();
        $otp = $this->getService('auth.otp');
        $session = $this->getService('session');
        $data = ['error' => '', 'message' => '', 'recoveryCodes' => [], 'csrf' => $this->csrfToken()->generate()];
        $status = 200;

        if ($request->method === 'POST') {
            $action = $request->body->get('action');
            $code = $request->body->get('code');
            $code = is_string($code) ? $code : '';
            $password = $request->body->get('password');
            $password = is_string($password) ? $password : '';
            $enabled = $otp->isEnabled($userId);

            if (!$this->csrfToken()->validate((string) ($request->body->get('csrf') ?? ''))) {
                $status = 403;
                $data['error'] = $this->translate('Your session has expired. Please try again.');
            } elseif ($action === 'start' && !$enabled) {
                $session->set(self::OTP_SETUP_SECRET, $otp->generateSecret());
            } elseif ($action === 'cancel') {
                $session->remove(self::OTP_SETUP_SECRET);
            } elseif ($action === 'confirm' && !$enabled && is_string($session->get(self::OTP_SETUP_SECRET))) {
                $codes = $otp->enable($userId, $session->get(self::OTP_SETUP_SECRET), $code);
                if ($codes === null) {
                    $status = 400;
                    $data['error'] = $this->translate('Invalid code.');
                } else {
                    $session->remove(self::OTP_SETUP_SECRET);
                    $data['recoveryCodes'] = $codes;
                    $data['message'] = $this->translate('Two-factor authentication is enabled.');
                }
            } elseif ($action === 'regenerate' && $enabled) {
                if (!$authenticationService->verifyPassword($userId, $password)) {
                    $status = 400;
                    $data['error'] = $this->translate('Invalid password.');
                } else {
                    $data['recoveryCodes'] = $otp->regenerateRecoveryCodes($userId);
                    $data['message'] = $this->translate('New recovery codes have been generated. The previous ones no longer work.');
                }
            } elseif ($action === 'disable' && $enabled) {
                if (!$authenticationService->verifyPassword($userId, $password)) {
                    $status = 400;
                    $data['error'] = $this->translate('Invalid password.');
                } elseif ($otp->isLocked($userId)) {
                    $status = 429;
                    $data['error'] = $this->translate('Too many invalid codes. Please try again in a few minutes.');
                } elseif (!$otp->verify($userId, $code)) {
                    $status = 400;
                    $data['error'] = $this->translate('Invalid code.');
                } else {
                    $otp->disable($userId);
                    $data['message'] = $this->translate('Two-factor authentication is disabled.');
                }
            }
        }

        $data['enabled'] = $otp->isEnabled($userId);
        $data['remainingRecoveryCodes'] = $data['enabled'] ? $otp->remainingRecoveryCodes($userId) : 0;
        $secret = $data['enabled'] ? null : $session->get(self::OTP_SETUP_SECRET);
        $data['setupSecret'] = is_string($secret) ? $secret : null;
        $data['qrCode'] = '';
        if ($data['setupSecret'] !== null) {
            $user = $this->getService('entity.manager')->getRepository('user')->findById($userId);
            $data['qrCode'] = $otp->qrCodeSvg($data['setupSecret'], $user->email ?? $userId);
        }

        // The page may show the secret or recovery codes: never cache it.
        return new Response($this->getService('view')->render('user/profile/otp', $data), $status, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
