<?php

return [
    'auth-provider' => [
        'table' => 'auth_provider',
        'auto_increment' => false,
        'fields' => [
            'id' => ['type' => 'string', 'required' => true],
            'title' => ['type' => 'string', 'required' => true],
            'provider_type' => ['type' => 'string', 'required' => true],
            'active' => ['type' => 'boolean', 'required' => true],
        ],
    ],
    'auth-user-provider' => [
        'table' => 'auth_user_provider',
        'primary_keys' => ['user_id', 'auth_provider_id'],
        'auto_increment' => false,
        'fields' => [
            'user_id' => ['type' => 'string', 'required' => true],
            'auth_provider_id' => ['type' => 'string', 'required' => true],
            'value' => ['type' => 'string', 'required' => true],
        ],
    ],
    // One-time ticket that starts an impersonation in the browser (see
    // App\User\Impersonation\ImpersonationService). The token is stored hashed.
    'auth-impersonation-ticket' => [
        'table' => 'auth_impersonation_ticket',
        'auto_increment' => false,
        'fields' => [
            'id' => ['type' => 'string', 'required' => true],
            'token' => ['type' => 'string', 'required' => true],
            'actor_id' => ['type' => 'string', 'required' => true],
            'target_id' => ['type' => 'string', 'required' => true],
            'redirect_uri' => ['type' => 'string', 'required' => true],
            'expires_at' => ['type' => 'datetime', 'required' => true],
        ],
    ],
];
