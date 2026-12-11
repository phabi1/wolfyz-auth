<?php

namespace App\Auth\Otp;

use App\Core\AppName;
use App\Core\Db\Db;
use App\Core\Db\Expr\AndX;
use App\Core\Entity\EntityManager;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Two-factor authentication of local accounts with a TOTP app, plus
 * single-use recovery codes for a lost phone.
 */
class OtpService
{
    public const TABLE = 'auth_user_otp';
    public const RECOVERY_SUBJECT = 'otp-recovery';
    public const RECOVERY_CODE_COUNT = 10;
    /** Consecutive failed codes before the account's OTP check is locked. */
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCK_DURATION = 900;

    private const RECOVERY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * The code a form posted: a recovery code when one was typed, otherwise
     * the digits of the app's code, one input each (code[]) or all in one.
     */
    public static function submittedCode(mixed $code, mixed $recoveryCode = null): string
    {
        if (is_string($recoveryCode) && trim($recoveryCode) !== '') {
            return $recoveryCode;
        }
        if (is_array($code)) {
            return implode('', array_filter($code, 'is_string'));
        }

        return is_string($code) ? $code : '';
    }

    private Db $db;
    private string $tokenTable;
    private \Closure $clock;
    private string $issuer;

    /**
     * @param string|null $issuer name shown in authenticator apps ("auth.otp.issuer"
     *                            parameter); the auth name when empty
     */
    public function __construct(
        EntityManager $entityManager,
        private readonly OtpSecretCipher $cipher,
        ?string $issuer = null,
        ?\Closure $clock = null,
        ?AppName $name = null,
    ) {
        $this->issuer = $issuer !== null && $issuer !== '' ? $issuer : ($name ?? new AppName())();
        $this->db = $entityManager->getDb();
        $this->tokenTable = $entityManager->getRepository('user-token')->getDefinition()->getTable();
        $this->clock = $clock ?? fn (): int => time();
    }

    public function isEnabled(string $userId): bool
    {
        return $this->row($userId) !== null;
    }

    public function generateSecret(): string
    {
        return Totp::generateSecret();
    }

    public function provisioningUri(string $secret, string $account): string
    {
        return Totp::provisioningUri($secret, $account, $this->issuer);
    }

    /** The provisioning URI as an inline SVG QR code. */
    public function qrCodeSvg(string $secret, string $account): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd()));
        $svg = $writer->writeString($this->provisioningUri($secret, $account));

        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg) ?? $svg;
    }

    /**
     * Enables OTP once the user proved their app produces valid codes.
     *
     * @return string[]|null the recovery codes (shown once), null if the code is wrong
     */
    public function enable(string $userId, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code, ($this->clock)());
        if ($step === null) {
            return null;
        }

        $this->db->beginTransaction();
        try {
            $this->db->delete(self::TABLE, $this->db->expr()->eq('user_id', $userId));
            $this->db->insert(self::TABLE, [
                'user_id' => $userId,
                'secret' => $this->cipher->encrypt($secret),
                'enabled_at' => date('Y-m-d H:i:s', ($this->clock)()),
                'last_step' => $step,
                'failed_attempts' => 0,
                'locked_until' => null,
            ]);
            $codes = $this->storeRecoveryCodes($userId);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollback();
            throw $exception;
        }

        return $codes;
    }

    public function disable(string $userId): void
    {
        $this->db->delete(self::TABLE, $this->db->expr()->eq('user_id', $userId));
        $this->deleteRecoveryCodes($userId);
    }

    /**
     * Its answer changes over time and after each failed verify().
     *
     * @phpstan-impure
     */
    public function isLocked(string $userId): bool
    {
        $row = $this->row($userId);

        return $row !== null && $row->locked_until !== null && strtotime($row->locked_until) > ($this->clock)();
    }

    /**
     * Checks a code from the app or a recovery code (which is then consumed).
     * Failures are counted: after MAX_FAILED_ATTEMPTS the check is locked for
     * LOCK_DURATION seconds, even for a valid code.
     */
    public function verify(string $userId, string $code): bool
    {
        $row = $this->row($userId);
        if ($row === null || $this->isLocked($userId)) {
            return false;
        }

        $valid = $this->verifyTotp($row, $code) || $this->consumeRecoveryCode($userId, $code);
        $this->recordAttempt($userId, $valid, (int) $row->failed_attempts);

        return $valid;
    }

    public function remainingRecoveryCodes(string $userId): int
    {
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM ' . $this->db->quote($this->tokenTable)
            . ' WHERE ' . $this->ownRecoveryCodes($userId)->build(),
        );
    }

    /** @return string[] the new recovery codes; the previous ones stop working */
    public function regenerateRecoveryCodes(string $userId): array
    {
        if (!$this->isEnabled($userId)) {
            throw new \LogicException('OTP is not enabled for this user.');
        }
        $this->db->beginTransaction();
        try {
            $codes = $this->storeRecoveryCodes($userId);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollback();
            throw $exception;
        }

        return $codes;
    }

    private function verifyTotp(\stdClass $row, string $code): bool
    {
        $lastStep = $row->last_step === null ? null : (int) $row->last_step;
        $step = Totp::verify($this->cipher->decrypt($row->secret), $code, ($this->clock)(), $lastStep);
        if ($step === null) {
            return false;
        }
        // Conditional update: of two concurrent requests with the same code, only one wins.
        $where = $this->db->expr()->and([
            $this->db->expr()->eq('user_id', $row->user_id),
            $this->db->expr()->or([
                $this->db->expr()->isNull('last_step'),
                $this->db->expr()->lt('last_step', (int) $step),
            ]),
        ]);

        return (int) $this->db->update(self::TABLE, ['last_step' => $step], $where) === 1;
    }

    private function consumeRecoveryCode(string $userId, string $code): bool
    {
        $code = strtolower(Totp::normalize($code));
        if (!preg_match('/\A[' . self::RECOVERY_ALPHABET . ']{10}\z/', $code)) {
            return false;
        }
        $where = $this->ownRecoveryCodes($userId)
            ->add($this->db->expr()->eq('token', $this->cipher->hashRecoveryCode($code)));

        return (int) $this->db->delete($this->tokenTable, $where) === 1;
    }

    private function recordAttempt(string $userId, bool $valid, int $failedAttempts): void
    {
        if ($valid) {
            $data = ['failed_attempts' => 0, 'locked_until' => null];
        } elseif ($failedAttempts + 1 >= self::MAX_FAILED_ATTEMPTS) {
            $data = ['failed_attempts' => 0, 'locked_until' => date('Y-m-d H:i:s', ($this->clock)() + self::LOCK_DURATION)];
        } else {
            $data = ['failed_attempts' => $failedAttempts + 1];
        }
        $this->db->update(self::TABLE, $data, $this->db->expr()->eq('user_id', $userId));
    }

    /** @return string[] */
    private function storeRecoveryCodes(string $userId): array
    {
        $this->deleteRecoveryCodes($userId);
        $codes = [];
        while (count($codes) < self::RECOVERY_CODE_COUNT) {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
            }
            $codes[$code] = substr($code, 0, 5) . '-' . substr($code, 5);
        }
        foreach (array_keys($codes) as $code) {
            $this->db->insert($this->tokenTable, [
                'id' => bin2hex(random_bytes(16)),
                'user_id' => $userId,
                'token_type' => self::RECOVERY_SUBJECT,
                'token' => $this->cipher->hashRecoveryCode((string) $code),
                'expires_at' => null,
            ]);
        }

        return array_values($codes);
    }

    private function deleteRecoveryCodes(string $userId): void
    {
        $this->db->delete($this->tokenTable, $this->ownRecoveryCodes($userId));
    }

    private function ownRecoveryCodes(string $userId): AndX
    {
        return $this->db->expr()->and([
            $this->db->expr()->eq('user_id', $userId),
            $this->db->expr()->eq('token_type', self::RECOVERY_SUBJECT),
        ]);
    }

    private function row(string $userId): ?\stdClass
    {
        $query = $this->db->createQuery()->select('*')->from(self::TABLE)
            ->where($this->db->expr()->eq('user_id', $userId));

        return $this->db->row($query) ?: null;
    }
}
