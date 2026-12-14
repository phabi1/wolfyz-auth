<?php

namespace App\Auth\Controller;

use App\Auth\Exception\EmailAlreadyExistsException;
use App\Auth\Exception\InvalidRegistrationException;
use App\Auth\Password\PasswordResetService;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Http\RedirectResponse;
use App\Core\Mvc\Controller\AbstractController;

class SignController extends AbstractController
{
    private const OTP_PENDING = 'otp_pending';
    /** Time allowed to type the OTP code once the password is checked. */
    private const OTP_PENDING_TTL = 300;
    /** Signed-in user still to replace their temporary password. */
    private const PASSWORD_CHANGE_PENDING = 'password_change_pending';
    /** Time allowed to choose the new password once the temporary one is checked. */
    private const PASSWORD_CHANGE_PENDING_TTL = 900;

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

                return $this->completeSignin($res->user->id);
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
            $code = \App\Auth\Otp\OtpService::submittedCode($request->body->get('code'), $request->body->get('recovery_code'));
            /** @var \App\Auth\Otp\OtpService $otp */
            $otp = $this->getService('auth.otp');
            $userId = $pending['user_id'];

            if (!$this->csrfToken()->validate($csrf)) {
                $data['error'] = $this->translate('Invalid CSRF token.');
            } elseif ($otp->isLocked($userId)) {
                $data['error'] = $this->translate('Too many invalid codes. Please try again in a few minutes.');
            } elseif ($otp->verify($userId, $code)) {
                $session->remove(self::OTP_PENDING);

                return $this->completeSignin($userId, ['mfa' => 'otp']);
            } else {
                // The failed attempt may just have locked the code.
                $data['error'] = $otp->isLocked($userId)
                    ? $this->translate('Too many invalid codes. Please try again in a few minutes.')
                    : $this->translate('Invalid code.');
            }
        }

        return new Response($this->getService('view')->render('auth/signin-otp', $data), 200, [
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * The user signed in with a temporary password: they choose their own
     * before getting in. The temporary password stops working.
     */
    public function passwordAction(Request $request): Response
    {
        if ($this->checkIsAlreadyLoggedIn()) {
            return new RedirectResponse($this->redirectTarget());
        }
        if (!in_array($request->method, ['GET', 'HEAD', 'POST'], true)) {
            return new Response('', 405, ['Allow' => 'GET, POST']);
        }

        $session = $this->getService('session');
        $pending = $session->get(self::PASSWORD_CHANGE_PENDING);
        $users = $this->getService('entity.manager')->getRepository('user');
        $user = is_array($pending) && ($pending['expires_at'] ?? 0) >= time()
            ? $users->findById((string) ($pending['user_id'] ?? '')) : null;
        if ($user === null || empty($user->password_temporary)) {
            $session->remove(self::PASSWORD_CHANGE_PENDING);

            return $this->redirectToRoute('auth-signin');
        }

        $data = ['errors' => [], 'csrf' => $this->csrfToken()->generate()];
        $status = 200;
        if ($request->method === 'POST') {
            $fields = [];
            foreach (['password', 'password_confirmation'] as $field) {
                $value = $request->body->get($field);
                $fields[$field] = is_string($value) ? $value : '';
            }
            $status = 400;
            if (!$this->csrfToken()->validate((string) ($request->body->get('csrf') ?? ''))) {
                $status = 403;
                $data['errors']['form'] = $this->translate('Your session has expired. Please try again.');
            } elseif (strlen($fields['password']) < 8 || strlen($fields['password']) > 72) {
                // bcrypt ignores everything after 72 bytes.
                $data['errors']['password'] = $this->translate('Password must contain between 8 and 72 bytes.');
            } elseif ($fields['password'] !== $fields['password_confirmation']) {
                $data['errors']['password_confirmation'] = $this->translate('The passwords do not match.');
            } elseif ($this->getService('auth.authentication')->verifyPassword($user->id, $fields['password'])) {
                $data['errors']['password'] = $this->translate('Choose a password different from the temporary one.');
            } else {
                // The repository hashes password_hash.
                $users->update($user->id, ['password_hash' => $fields['password'], 'password_temporary' => false]);
                $this->getService('user.token')->revokeUserTokens($user->id, PasswordResetService::SUBJECT);
                $session->remove(self::PASSWORD_CHANGE_PENDING);
                $loginData = is_array($pending['login_data'] ?? null) ? $pending['login_data'] : [];
                $this->getService('auth.authentication')->login($user->id, 'local', $loginData);

                return new RedirectResponse($this->redirectTarget());
            }
        }

        return new Response($this->getService('view')->render('auth/signin-password', $data), $status, [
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

    /**
     * Every factor is checked: signs the user in, unless their password is
     * temporary and must be replaced first.
     *
     * @param array<string, mixed> $loginData
     */
    private function completeSignin(string $userId, array $loginData = []): Response
    {
        $user = $this->getService('entity.manager')->getRepository('user')->findById($userId);
        if ($user !== null && !empty($user->password_temporary)) {
            $this->getService('session')->set(self::PASSWORD_CHANGE_PENDING, [
                'user_id' => $userId,
                'login_data' => $loginData,
                'expires_at' => time() + self::PASSWORD_CHANGE_PENDING_TTL,
            ]);

            return $this->redirectToRoute('auth-signin-password');
        }
        $this->getService('auth.authentication')->login($userId, 'local', $loginData);

        return new RedirectResponse($this->redirectTarget());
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
