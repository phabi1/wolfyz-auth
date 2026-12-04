<?php

namespace App\Auth\Otp;

use App\Core\Config\Parameters;

/**
 * Encrypts the TOTP secrets at rest (libsodium secretbox), so that a database
 * dump alone does not allow generating codes.
 *
 * The key is derived from the "auth.otp.encryption_key" parameter, or from
 * "auth.oidc.encryption_key" when it is not set. Changing that key makes the
 * stored secrets unreadable: users would have to enroll again.
 */
class OtpSecretCipher
{
    private const PREFIX = 'v1:';

    private ?string $key = null;

    public function __construct(private readonly Parameters $parameters)
    {
    }

    public function encrypt(string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key()));
    }

    public function decrypt(string $payload): string
    {
        $raw = str_starts_with($payload, self::PREFIX)
            ? base64_decode(substr($payload, strlen(self::PREFIX)), true) : false;
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Malformed OTP secret.');
        }
        $secret = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key(),
        );
        if ($secret === false) {
            throw new \RuntimeException('The OTP secret cannot be decrypted: has the encryption key changed?');
        }

        return $secret;
    }

    /** Keyed hash of a recovery code (stored instead of the code). */
    public function hashRecoveryCode(string $code): string
    {
        return hash_hmac('sha256', $code, $this->key());
    }

    private function key(): string
    {
        if ($this->key === null) {
            $material = (string) ($this->parameters->get('auth.otp.encryption_key') ?: $this->parameters->get('auth.oidc.encryption_key'));
            if ($material === '') {
                throw new \RuntimeException('No OTP encryption key configured (auth.otp.encryption_key or auth.oidc.encryption_key).');
            }
            $this->key = hash_hmac('sha256', 'wolf-auth-otp', $material, true);
        }

        return $this->key;
    }
}
