<?php

namespace App\Oidc\Server\Entity;

use League\OAuth2\Server\Entities\UserEntityInterface;

class UserEntity implements UserEntityInterface
{
    /** Every account uses the site in French. */
    public const LOCALE = 'fr-FR';

    public function __construct(
        private readonly string $identifier,
        public readonly string $email = '',
        public readonly string $name = '',
        public readonly ?string $givenName = null,
        public readonly ?string $familyName = null,
        public readonly bool $emailVerified = false,
        /** @var string[] role identifiers ("roles" scope) */
        public readonly array $roles = [],
        /** @var string[] permissions granted by the roles ("roles" scope) */
        public readonly array $permissions = [],
        /** Unix time of the last change of the account */
        public readonly ?int $updatedAt = null,
    ) {
    }

    /**
     * Claims of the "profile" scope, shared by the ID token and the userinfo
     * endpoint. Unknown values are left out.
     *
     * @return array<string, string|int>
     */
    public function profileClaims(): array
    {
        $claims = ['name' => $this->name];
        if ($this->email !== '') {
            $claims['preferred_username'] = $this->email;
        }
        if ($this->givenName !== null) {
            $claims['given_name'] = $this->givenName;
        }
        if ($this->familyName !== null) {
            $claims['family_name'] = $this->familyName;
        }
        $claims['locale'] = self::LOCALE;
        if ($this->updatedAt !== null) {
            $claims['updated_at'] = $this->updatedAt;
        }

        return $claims;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }
}
