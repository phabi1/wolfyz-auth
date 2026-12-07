<?php

namespace App\Tests\Oidc;

use App\Oidc\Introspection;
use PHPUnit\Framework\TestCase;

class IntrospectionTest extends TestCase
{
    public function testPublishesTheFieldsRequiredByOidcDiscovery(): void
    {
        $document = (new Introspection('https://auth.example.com'))->build();

        foreach ([
            'issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri',
            'response_types_supported', 'subject_types_supported', 'id_token_signing_alg_values_supported',
        ] as $field) {
            self::assertArrayHasKey($field, $document);
        }
        self::assertSame('https://auth.example.com', $document['issuer']);
        self::assertContains('code', $document['response_types_supported']);
        self::assertContains('RS256', $document['id_token_signing_alg_values_supported']);
        self::assertContains('openid', $document['scopes_supported']);
        self::assertContains('preferred_username', $document['claims_supported']);
    }
}
