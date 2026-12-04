<?php

return [
    'app_env' => getenv('APP_ENV') ?: 'production',
    'db' => [
        'dsn' => 'mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
        'username' => getenv('DB_USERNAME'),
        'password' => getenv('DB_PASSWORD'),
    ],
    'app' => [
        // Name shown to users: page titles, emails, authenticator apps.
        'name' => getenv('APP_NAME') ?: 'Wolf Auth',
    ],
    'auth' => [
        // Two-factor authentication (TOTP): name shown in authenticator apps,
        // app.name when empty.
        'otp' => [
            'issuer' => getenv('OTP_ISSUER') ?: '',
        ],
        'oidc' => [
            'cors' => [
                'allowed_origins' => array_values(array_filter(array_map(
                    'trim', explode(',', getenv('OIDC_CORS_ALLOWED_ORIGINS') ?: ''),
                ))),
            ],
            'issuer' => getenv('OIDC_ISSUER'),
            'private_key' => getenv('OIDC_PRIVATE_KEY'),
            'public_key' => dirname(getenv('OIDC_PRIVATE_KEY')) . '/oauth2-public.key',
            'passphrase' => getenv('OIDC_PASSPHRASE') ?: null,
            'encryption_key' => getenv('OIDC_ENCRYPTION_KEY'),
            'access_token_ttl' => 'PT1H',
            'refresh_token_ttl' => 'P1M',
            'auth_code_ttl' => 'PT10M',
        ],
    ],
    // Language of the pages and emails (<html lang>, Content-Language).
    'language' => getenv('APP_LANGUAGE') ?: 'fr',
    // Variables given to every view (templates, layouts and emails), e.g.
    // ['siteColor' => '#9e1c1c'].
    'view' => [
        'globals' => [],
    ],
    // Club contact address given in security emails (e.g. "contact the
    // club"); falls back to mail.from.email when empty.
    'contact' => [
        'email' => getenv('CONTACT_EMAIL') ?: '',
    ],
    'mail' => [
        'from' => [
            'email' => getenv('MAIL_FROM_EMAIL') ?: '',
            // app.name when empty
            'name' => getenv('MAIL_FROM_NAME') ?: '',
        ],
        'smtp' => [
            'host' => getenv('SMTP_HOST') ?: '',
            'port' => (int) (getenv('SMTP_PORT') ?: 587),
            'username' => getenv('SMTP_USERNAME') ?: '',
            'password' => getenv('SMTP_PASSWORD') ?: '',
            'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls',
        ],
    ],
];
