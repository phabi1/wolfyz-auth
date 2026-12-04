<?php

namespace App\Auth\Controller;

use App\Auth\Email\EmailVerificationService;
use App\Auth\Exception\EmailAlreadyExistsException;
use App\Auth\Exception\InvalidRegistrationException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\RedirectResponse;
use App\Core\Mvc\Controller\AbstractController;

class SignController extends AbstractController
{
    private const OTP_PENDING = 'otp_pending';
    /** Time allowed to type the OTP code once the password is checked. */
    private const OTP_PENDING_TTL = 300;

    public function signinAction(Request $request): Response
    {
        if ($this->checkIsAlreadyLoggedIn()) {
            return new RedirectResponse($this->redirectTarget());
        }

        $data = ['email' => '', 'error' => '', 'csrf' => $this->csrfToken()->generate()];

        if ($request->method === 'POST') {
            $csrf = (string) ($request->body->get('csrf') ?? '');
            if (!$this->csrfToken()->validate($csrf)) {
                $data['error'] = $this->translate('Invalid CSRF token.');

                return $this->render('auth/signin', $data);
            }
            $email = trim((string) ($request->body->get('email') ?? ''));
            $password = (string) ($request->body->get('password') ?? '');
            $data['email'] = $email;

            $authenticationService = $this->getService('auth.authentication');
            $res = $authenticationService->validate($email, $password);

            if ($res->valid) {
                if ($this->getService('auth.otp')->isEnabled($res->user->id)) {
                    // Password checked: the second factor is still required.
                    $this->getService('session')->set(self::OTP_PENDING, [
                        'user_id' => $res->user->id,
                        'expires_at' => time() + self::OTP_PENDING_TTL,
                    ]);

                    return $this->redirectToRoute('auth-signin-otp');
                }
                $authenticationService->login($res->user->id);

                return new RedirectResponse($this->redirectTarget());
            }

            $data['error'] = $this->translate('Invalid email or password.');
        }

        return $this->render('auth/signin', $data);
    }

    public function otpAction(Request $request): Response
    {
        if ($this->checkIsAlreadyLoggedIn()) {
            return new RedirectResponse($this->redirectTarget());
        }

        $session = $this->getService('session');
        $pending = $session->get(self::OTP_PENDING);
        if (!is_array($pending) || ($pending['expires_at'] ?? 0) < time()) {
            $session->remove(self::OTP_PENDING);

            return $this->redirectToRoute('auth-signin');
        }

        $data = ['error' => '', 'csrf' => $this->csrfToken()->generate()];
        if ($request->method === 'POST') {
            $csrf = (string) ($request->body->get('csrf') ?? '');
            $code = $request->body->get('code');
            $code = is_string($code) ? $code : '';
            $otp = $this->getService('auth.otp');
            $userId = $pending['user_id'];

            if (!$this->csrfToken()->validate($csrf)) {
                $data['error'] = $this->translate('Invalid CSRF token.');
            } elseif ($otp->isLocked($userId)) {
                $data['error'] = $this->translate('Too many invalid codes. Please try again in a few minutes.');
            } elseif ($otp->verify($userId, $code)) {
                $session->remove(self::OTP_PENDING);
                $this->getService('auth.authentication')->login($userId, 'local', ['mfa' => 'otp']);

                return new RedirectResponse($this->redirectTarget());
            } elseif ($otp->isLocked($userId)) {
                $data['error'] = $this->translate('Too many invalid codes. Please try again in a few minutes.');
            } else {
                $data['error'] = $this->translate('Invalid code.');
            }
        }

        return new Response($this->getService('view')->render('auth/signin-otp', $data), 200, [
            'Cache-Control' => 'no-store',
        ]);
    }

    public function signupAction(Request $request): Response
    {
        if ($this->checkIsAlreadyLoggedIn()) {
            return new RedirectResponse($this->redirectTarget());
        }

        $data = ['email' => '', 'firstname' => '', 'lastname' => '', 'error' => '', 'csrf' => $this->csrfToken()->generate()];

        if ($request->method === 'POST') {
            $csrf = (string) ($request->body->get('csrf') ?? '');
            if (!$this->csrfToken()->validate($csrf)) {
                $data['error'] = $this->translate('Invalid CSRF token.');

                return $this->render('auth/signup', $data);
            }

            $email = trim((string) ($request->body->get('email') ?? ''));
            $password = (string) ($request->body->get('password') ?? '');
            $firstname = trim((string) ($request->body->get('firstname') ?? ''));
            $lastname = trim((string) ($request->body->get('lastname') ?? ''));
            $data['email'] = $email;
            $data['firstname'] = $firstname;
            $data['lastname'] = $lastname;

            try {
                $user = $this->useCaseBus('auth.register-user', [
                    'email' => $email,
                    'password' => $password,
                    'firstname' => $firstname,
                    'lastname' => $lastname,
                ]);
                $this->getService('auth.authentication')->login($user->id);
                // Best effort: if it fails, the profile offers to send it again.
                if ($this->getService('auth.email-verification')->sendLink($user->id)) {
                    $this->getService('session')->set(EmailVerificationService::SESSION_SENT_AT, time());
                }
                return new RedirectResponse($this->redirectTarget());
            } catch (EmailAlreadyExistsException) {
                $data['error'] = $this->translate('Email already exists');
            } catch (InvalidRegistrationException $e) {
                $data['error'] = $this->translate($e->getMessage());
            } catch (\Throwable $e) {
                error_log(sprintf('Signup failed: %s', $e));
                $data['error'] = $this->translate('Unexpected error');
            }
        }

        return $this->render('auth/signup', $data);
    }

    public function signoutAction(Request $request): Response
    {
        $this->getService('auth.authentication')->logout();

        $query = $request->query;
        $redirect = $this->getService('oidc.post-logout-redirect')->resolve(
            $this->stringParam($query->get('post_logout_redirect_uri')),
            $this->stringParam($query->get('client_id')),
            $this->stringParam($query->get('id_token_hint')),
            $this->stringParam($query->get('state')),
        );

        return new RedirectResponse($redirect ?? '/signin');
    }

    private function stringParam(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function checkIsAlreadyLoggedIn(): bool
    {
        return $this->getService('auth.authentication')->isLoggedIn();
    }

    private function redirectTarget(): string
    {
        $session = $this->getService('session');
        $target = $session->get('pending_authorize', '/');
        $session->remove('pending_authorize');

        return $target;
    }
}
