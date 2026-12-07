<?php

namespace App\Oidc;

class Introspection
{
    private $issuer;

    public function __construct($issuer) {
        $this->issuer = $issuer;
    }

    public function build() {
        return [
            'issuer' => $this->issuer,
            'introspect_endpoint' => $this->issuer . '/.well-known/openid-configuration',
            'jwks_uri' => $this->issuer . '/.well-known/jwks.json',
            'authorization_endpoint' => $this->issuer . '/oidc/authorize',
            'token_endpoint' => $this->issuer . '/oidc/token',
            'userinfo_endpoint' => $this->issuer . '/oidc/userinfo',
            'end_session_endpoint' => $this->issuer . '/signout',
            'grant_types_supported' => $this->getGrantTypesSupported(),
            'response_types_supported' => ['code'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'scopes_supported' => ['openid', 'profile', 'email', 'roles', 'api', 'users'],
            'claims_supported' => [
                'iss', 'sub', 'aud', 'exp', 'iat', 'nonce',
                'name', 'preferred_username', 'given_name', 'family_name', 'locale', 'updated_at',
                'email', 'email_verified',
                'roles', 'permissions',
            ],
        ];
    }

    private function getGrantTypesSupported() {
        return [
            'authorization_code',
            'refresh_token',
            'client_credentials',
            'password',
        ];
    }
}