<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Two-factor authentication with a time-based one-time password (TOTP,
 * RFC 6238). One row per user who enabled it:
 * - secret: the shared TOTP secret, encrypted (see App\Auth\Otp\OtpSecretCipher);
 * - last_step: the last accepted 30-second time step, so that a code cannot be
 *   used twice;
 * - failed_attempts / locked_until: brute-force protection.
 *
 * The single-use recovery codes are stored hashed in auth_user_token
 * (token_type "otp-recovery").
 */
final class CreateUserOtp extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS auth_user_otp (
                user_id VARCHAR(64) NOT NULL PRIMARY KEY,
                secret VARCHAR(255) NOT NULL,
                enabled_at DATETIME NOT NULL,
                last_step BIGINT NULL,
                failed_attempts INT NOT NULL DEFAULT 0,
                locked_until DATETIME NULL,
                CONSTRAINT user_otp_user FOREIGN KEY (user_id) REFERENCES auth_user (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            SQL);
    }

    public function down(): void
    {
        $this->execute("DELETE FROM auth_user_token WHERE token_type = 'otp-recovery'");
        $this->execute('DROP TABLE IF EXISTS auth_user_otp');
    }
}
