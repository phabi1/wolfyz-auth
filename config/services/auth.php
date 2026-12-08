<?php

return [
    'auth.controller.home' => [
        'class' => App\Auth\Controller\HomeController::class,
        'tags' => [['name' => 'controller', 'value' => 'auth.home']],
    ],
    'auth.password-reset' => [
        'class' => App\Auth\Password\PasswordResetService::class,
        'arguments' => ['@entity.manager', '@user.token', '@mailer', '!base_url', '@auth.password-changed-notifier', '@auth.club-contact'],
    ],
    'auth.club-contact' => [
        'class' => App\Auth\Email\ClubContact::class,
        'arguments' => ['@parameters'],
    ],
    'auth.password-changed-notifier' => [
        'class' => App\Auth\Password\PasswordChangedNotifier::class,
        'arguments' => ['@mailer', '!base_url', '@auth.club-contact'],
    ],
    'auth.email-verification' => [
        'class' => App\Auth\Email\EmailVerificationService::class,
        'arguments' => ['@entity.manager', '@user.token', '@mailer', '!base_url', '@auth.club-contact'],
    ],
    'auth.email-changed-notifier' => [
        'class' => App\Auth\Email\EmailChangedNotifier::class,
        'arguments' => ['@mailer', '@auth.club-contact'],
    ],
    'auth.controller.email' => [
        'class' => App\Auth\Controller\EmailController::class,
        'tags' => [['name' => 'controller', 'value' => 'auth.email']],
    ],
    'auth.controller.password' => [
        'class' => App\Auth\Controller\PasswordController::class,
        'tags' => [['name' => 'controller', 'value' => 'auth.password']],
    ],
    'auth.authentication' => [
        'class' => App\Auth\Authentication\AuthenticationService::class,
        'arguments' => [
            '@entity.manager',
            '@user.password-encoder',
            '@session'
        ]
    ],
    'auth.otp.cipher' => [
        'class' => App\Auth\Otp\OtpSecretCipher::class,
        'arguments' => ['@parameters'],
    ],
    'auth.otp' => [
        'class' => App\Auth\Otp\OtpService::class,
        'arguments' => ['@entity.manager', '@auth.otp.cipher', '!auth.otp.issuer', null, '@app.name'],
    ],
    'auth.command.otp-disable' => [
        'class' => App\Auth\Command\DisableOtpCommand::class,
        'arguments' => ['@entity.manager', '@auth.otp'],
        'tags' => [['name' => 'command', 'command' => 'user:otp-disable']],
    ],
    'auth.controller.impersonation' => [
        'class' => App\Auth\Controller\ImpersonationController::class,
        'tags' => [['name' => 'controller', 'value' => 'auth.impersonation']],
    ],
    // $impersonation in the views: the banner of an impersonated session.
    'auth.impersonation.banner' => [
        'class' => App\Auth\Impersonation\ImpersonationBanner::class,
        'tags' => [['name' => 'view.global', 'value' => 'impersonation']],
    ],
    'auth.controller.sign' => [
        'class' => App\Auth\Controller\SignController::class,
        'tags' => [['name' => 'controller', 'value' => 'auth.sign']]
    ],
    'auth.use-case.register-user' => [
        'class' => App\Auth\UseCase\RegisterUserUseCase::class,
        'arguments' => ['@entity.manager', '@auth.email-verification'],
        'tags' => [['name' => 'use-case', 'value' => 'auth.register-user']],
    ],
];