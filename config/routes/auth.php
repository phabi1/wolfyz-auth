<?php
return [
    'auth-home' => [
        'type' => 'literal',
        'path' => '/',
        'controller' => 'auth.home',
        'action' => 'index',
    ],
    'auth-password-forgot' => [
        'type' => 'literal',
        'path' => '/auth/password/forgot',
        'controller' => 'auth.password',
        'action' => 'forgot',
    ],
    'auth-password-reset' => [
        'type' => 'literal',
        'path' => '/auth/password/reset',
        'controller' => 'auth.password',
        'action' => 'reset',
    ],
    'auth-signin' =>
        [
            'type' => 'literal',
            'path' => '/signin',
            'controller' => 'auth.sign',
            'action' => 'signin',
        ],
    'auth-email-verify' => [
        'type' => 'literal',
        'path' => '/auth/email/verify',
        'controller' => 'auth.email',
        'action' => 'verify',
    ],
    'auth-signin-otp' => [
        'type' => 'literal',
        'path' => '/signin/otp',
        'controller' => 'auth.sign',
        'action' => 'otp',
    ],
    'auth-signin-password' => [
        'type' => 'literal',
        'path' => '/signin/password',
        'controller' => 'auth.sign',
        'action' => 'password',
    ],
    'auth-signup' =>
        [
            'type' => 'literal',
            'path' => '/signup',
            'controller' => 'auth.sign',
            'action' => 'signup',
        ],
    'auth-impersonate' => [
        'type' => 'literal',
        'path' => '/impersonate',
        'controller' => 'auth.impersonation',
        'action' => 'start',
    ],
    'auth-impersonate-stop' => [
        'type' => 'literal',
        'path' => '/impersonate/stop',
        'controller' => 'auth.impersonation',
        'action' => 'stop',
    ],
    'auth-signout' =>
        [
            'type' => 'literal',
            'path' => '/signout',
            'controller' => 'auth.sign',
            'action' => 'signout',
        ]
];