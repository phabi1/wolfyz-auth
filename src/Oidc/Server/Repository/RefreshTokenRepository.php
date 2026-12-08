<?php

namespace App\Oidc\Server\Repository;

use App\Core\Db\Db;
use App\Core\Entity\EntityManager;
use App\Core\Entity\EntityRepositoryInterface;
use App\Oidc\Server\Entity\RefreshTokenEntity;
use App\Oidc\Server\ImpersonationContext;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    private readonly EntityRepositoryInterface $refreshTokenEntityRepository;
    private readonly EntityRepositoryInterface $accessTokenEntityRepository;

    public function __construct(EntityManager $entityManager)
    {
        $this->refreshTokenEntityRepository = $entityManager->getRepository('oidc-refresh-token');
        $this->accessTokenEntityRepository = $entityManager->getRepository('oidc-access-token');
    }

    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        
        $this->refreshTokenEntityRepository->insert([
            'id' => $refreshTokenEntity->getIdentifier(),
            'access_token_id' => $refreshTokenEntity->getAccessToken()->getIdentifier(),
            'expires_at' => $refreshTokenEntity->getExpiryDateTime()->getTimestamp(),
        ]);
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        $this->refreshTokenEntityRepository->update($tokenId, ['revoked' => 1]);
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        $row = $this->refreshTokenEntityRepository->findOne(['id' => ['eq' => $tokenId]]);

        // Checked by the refresh token grant just before issuing the new
        // access token: an impersonation goes on with the new tokens.
        $accessToken = $row ? $this->accessTokenEntityRepository->findOne(['id' => ['eq' => $row->access_token_id]]) : null;
        ImpersonationContext::set($accessToken->impersonator_id ?? null);

        return !$row || (bool) $row->revoked;
    }
}
