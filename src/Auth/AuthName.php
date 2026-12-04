<?php

namespace App\Auth;

/**
 * Name of the authentication server shown to users ("auth.name" parameter):
 * page titles, emails, default issuer in authenticator apps. Every view gets
 * it as $authName (global view variable).
 */
final class AuthName
{
    public const DEFAULT = 'Wolf Auth';

    public function __construct(private readonly ?string $name = null)
    {
    }

    public function __invoke(): string
    {
        return $this->name !== null && $this->name !== '' ? $this->name : self::DEFAULT;
    }
}
