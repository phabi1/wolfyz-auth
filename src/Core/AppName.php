<?php

namespace App\Core;

/**
 * Name of the application shown to users ("app.name" parameter):
 * page titles, emails, default issuer in authenticator apps. Every view gets
 * it as $appName (global view variable).
 */
final class AppName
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
