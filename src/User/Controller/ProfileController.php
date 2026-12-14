<?php

namespace App\User\Controller;

use App\Auth\Password\PasswordResetService;
use App\Core\Http\RedirectResponse;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Mvc\Controller\AbstractController;
use App\User\Exception\UserValidationException;

class ProfileController extends AbstractController
{
    /** Secret being enrolled, kept in the session until the user confirms a code. */
    private const OTP_SETUP_SECRET = 'otp_setup_secret';
    /** One-time message shown on the profile page after a redirect. */
    private const FLASH = 'profile_flash';
    private const EDITABLE_FIELDS = ['firstname', 'lastname', 'email'];

    public function indexAction(Request $request): Response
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

        $session = $this->getService('session');
        $message = $session->get(self::FLASH, '');
        $session->remove(self::FLASH);

        return $this->render('user/profile/index', [
            'message' => is_string($message) ? $message : '',
            'csrf' => $this->csrfToken()->generate(),
            'user' => $user,
            'roles' => array_column($this->getService('user.roles')->rolesForUsers([$userId], true)[$userId] ?? [], 'label'),
            'otpEnabled' => $this->getService('auth.otp')->isEnabled($userId),
        ]);
    }

    /**
     * The user edits their own first name, last name and email. Changing the
     * email requires the current password and marks it as not verified.
     */
    public function editAction(Request $request): Response
    {
        $authenticationService = $this->getService('auth.authentication');
        if (!$authenticationService->isLoggedIn()) {
            return new RedirectResponse('/signin');
        }
        if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
            return new Response('', 405, ['Allow' => 'GET, POST']);
        }
        $userId = $authenticationService->getIdentity()->getId();
        $user = $this->getService('entity.manager')->getRepository('user')->findById($userId);
        if ($user === null) {
            $authenticationService->logout();

            return new RedirectResponse('/signin');
        }

        $data = ['errors' => [], 'csrf' => $this->csrfToken()->generate()];
        foreach (self::EDITABLE_FIELDS as $field) {
            $data[$field] = (string) ($user->$field ?? '');
        }
        $status = 200;

        if ($request->method === 'POST') {
            $values = [];
            foreach (self::EDITABLE_FIELDS as $field) {
                $value = $request->body->get($field);
                $values[$field] = is_string($value) ? trim($value) : '';
                $data[$field] = $values[$field];
            }
            $password = $request->body->get('password');
            $password = is_string($password) ? $password : '';
            $emailChanged = $values['email'] !== $user->email;

            if (!$this->csrfToken()->validate((string) ($request->body->get('csrf') ?? ''))) {
                $status = 403;
                $data['errors']['form'] = $this->translate('Your session has expired. Please try again.');
            } elseif ($emailChanged && !$authenticationService->verifyPassword($userId, $password)) {
                $status = 400;
                $data['errors']['password'] = $this->translate('Your current password is required to change your email.');
            } else {
                if ($emailChanged) {
                    // Nobody checked that the new address belongs to the user.
                    $values['email_verified'] = false;
                } else {
                    unset($values['email']);
                }
                try {
                    // System call (null actor): the user only changes their own whitelisted fields.
                    $this->getService('user.admin')->update($userId, $values, null);
                    $message = $this->translate('Your information has been updated.');
                    if ($emailChanged) {
                        $message .= ' ' . $this->verificationMessage($this->sendVerificationLink($userId), $values['email']);
                    }
                    $this->getService('session')->set(self::FLASH, $message);

                    return $this->redirectToRoute('user-profile');
                } catch (UserValidationException $exception) {
                    $status = 400;
                    foreach ($exception->getErrors() as $field => $error) {
                        $data['errors'][$field] = $this->translate($error);
                    }
                }
            }
        }

        return new Response($this->getService('view')->render('user/profile/edit', $data), $status, [
            'Cache-Control' => 'no-store',
        ]);
    }

    /** POST: emails a new verification link to the user's unverified address. */
    public function emailVerificationAction(Request $request): Response
    {
        $authenticationService = $this->getService('auth.authentication');
        if (!$authenticationService->isLoggedIn()) {
            return new RedirectResponse('/signin');
        }
        if ($request->method !== 'POST') {
            return new Response('', 405, ['Allow' => 'POST']);
        }
        $userId = $authenticationService->getIdentity()->getId();
        $session = $this->getService('session');
        $user = $this->getService('entity.manager')->getRepository('user')->findById($userId);

        if (!$this->csrfToken()->validate((string) ($request->body->get('csrf') ?? ''))) {
            $message = $this->translate('Your session has expired. Please try again.');
        } elseif ($user === null || $user->email_verified) {
            return $this->redirectToRoute('user-profile');
        } elseif ($this->getService('auth.email-verification')->sentRecently($userId)) {
            $message = $this->translate('A verification email was just sent. Please wait a minute before asking again.');
        } else {
            $message = $this->verificationMessage($this->sendVerificationLink($userId), $user->email);
        }
        $session->set(self::FLASH, $message);

        return $this->redirectToRoute('user-profile');
    }

    private function sendVerificationLink(string $userId): bool
    {
        return $this->getService('auth.email-verification')->sendLink($userId);
    }

    private function verificationMessage(bool $sent, string $email): string
    {
        return $sent
            ? $this->translate('A verification link has been sent to {email}.', ['email' => $email])
            : $this->translate('The verification email could not be sent. Please try again later from your profile.');
    }

    /**
     * The user changes their password, after typing the current one. Pending
     * password reset links stop working and an alert is emailed.
     */
    public function passwordAction(Request $request): Response
    {
        $authenticationService = $this->getService('auth.authentication');
        if (!$authenticationService->isLoggedIn()) {
            return new RedirectResponse('/signin');
        }
        if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
            return new Response('', 405, ['Allow' => 'GET, POST']);
        }
        if ($authenticationService->getIdentity()->isImpersonated()) {
            return $this->impersonationForbidden();
        }
        $userId = $authenticationService->getIdentity()->getId();
        $data = ['errors' => [], 'csrf' => $this->csrfToken()->generate()];
        $status = 200;

        if ($request->method === 'POST') {
            $fields = [];
            foreach (['current_password', 'password', 'password_confirmation'] as $field) {
                $value = $request->body->get($field);
                $fields[$field] = is_string($value) ? $value : '';
            }
            $status = 400;
            if (!$this->csrfToken()->validate((string) ($request->body->get('csrf') ?? ''))) {
                $status = 403;
                $data['errors']['form'] = $this->translate('Your session has expired. Please try again.');
            } elseif (!$authenticationService->verifyPassword($userId, $fields['current_password'])) {
                $data['errors']['current_password'] = $this->translate('Invalid password.');
            } elseif (strlen($fields['password']) < 8 || strlen($fields['password']) > 72) {
                // bcrypt ignores everything after 72 bytes.
                $data['errors']['password'] = $this->translate('Password must contain between 8 and 72 bytes.');
            } elseif ($fields['password'] !== $fields['password_confirmation']) {
                $data['errors']['password_confirmation'] = $this->translate('The passwords do not match.');
            } else {
                // The repository hashes password_hash.
                $user = $this->getService('entity.manager')->getRepository('user')
                    ->update($userId, ['password_hash' => $fields['password'], 'password_temporary' => false]);
                $this->getService('user.token')->revokeUserTokens($userId, PasswordResetService::SUBJECT);
                $this->getService('auth.password-changed-notifier')->notify($user->email);
                $this->getService('session')->set(self::FLASH, $this->translate('Your password has been changed.'));

                return $this->redirectToRoute('user-profile');
            }
        }

        return new Response($this->getService('view')->render('user/profile/password', $data), $status, [
            'Cache-Control' => 'no-store',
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

        if ($authenticationService->getIdentity()->isImpersonated()) {
            return $this->impersonationForbidden();
        }
        $userId = $authenticationService->getIdentity()->getId();
        $otp = $this->getService('auth.otp');
        $session = $this->getService('session');
        $data = ['error' => '', 'message' => '', 'recoveryCodes' => [], 'csrf' => $this->csrfToken()->generate()];
        $status = 200;

        if ($request->method === 'POST') {
            $action = $request->body->get('action');
            $code = \App\Auth\Otp\OtpService::submittedCode($request->body->get('code'), $request->body->get('recovery_code'));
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

    /**
     * The password and the second factor belong to the user: an administrator
     * signed in as them cannot change them.
     */
    private function impersonationForbidden(): Response
    {
        $this->getService('session')->set(
            self::FLASH,
            $this->translate('This page is not available while you are signed in as another user.'),
        );

        return $this->redirectToRoute('user-profile');
    }
}
