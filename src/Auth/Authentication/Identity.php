<?php

namespace App\Auth\Authentication;

class Identity
{
    private string $id = '';

    /**
     * @param string|null $impersonatorId the administrator signed in as this
     *                                    user (impersonation), if any
     */
    public function __construct(string $id, private readonly ?string $impersonatorId = null)
    {
        $this->id = $id;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function isGuest(): bool
    {
        return $this->id === '';
    }

    public function getImpersonatorId(): ?string
    {
        return $this->impersonatorId;
    }

    public function isImpersonated(): bool
    {
        return $this->impersonatorId !== null;
    }
}
