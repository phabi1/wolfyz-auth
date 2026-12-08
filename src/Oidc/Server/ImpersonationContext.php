<?php

namespace App\Oidc\Server;

/**
 * Carries the administrator who impersonates the user from the /authorize
 * request (session) to the authorization code, then from the code or the
 * refresh token to the access token issued at the /token endpoint ("impersonator"
 * claim). Same pattern as NonceContext: one PHP process handles one request.
 */
class ImpersonationContext
{
    private static ?string $impersonatorId = null;

    public static function set(?string $impersonatorId): void
    {
        self::$impersonatorId = $impersonatorId !== '' ? $impersonatorId : null;
    }

    public static function get(): ?string
    {
        return self::$impersonatorId;
    }
}
