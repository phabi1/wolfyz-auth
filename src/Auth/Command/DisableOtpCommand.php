<?php

namespace App\Auth\Command;

use App\Auth\Otp\OtpService;
use App\Core\Command\CommandInterface;
use App\Core\Command\Input;
use App\Core\Entity\EntityManager;
use App\User\Repository\UserRepositoryInterface;

/**
 * Turns two-factor authentication off for a user who lost their phone and
 * their recovery codes: bin/console user:otp-disable <email>
 */
class DisableOtpCommand implements CommandInterface
{
    public function __construct(private readonly EntityManager $entityManager, private readonly OtpService $otp)
    {
    }

    public function execute(Input $input): int
    {
        $email = trim((string) $input->arguments->get(0));
        if ($email === '') {
            fwrite(STDERR, "Usage: bin/console user:otp-disable <email>\n");
            return 1;
        }
        $repository = $this->entityManager->getRepository('user');
        if (!$repository instanceof UserRepositoryInterface) {
            throw new \LogicException('The "user" repository must implement ' . UserRepositoryInterface::class . '.');
        }
        $user = $repository->findByEmail($email);
        if (!$user) {
            fwrite(STDERR, "No user with the email {$email}.\n");
            return 1;
        }
        if (!$this->otp->isEnabled($user->id)) {
            fwrite(STDOUT, "Two-factor authentication is not enabled for {$email}.\n");
            return 0;
        }
        $this->otp->disable($user->id);
        fwrite(STDOUT, "Two-factor authentication disabled for {$email}.\n");

        return 0;
    }

    public static function getName(): string
    {
        return 'user:otp-disable';
    }

    public static function getDescription(): string
    {
        return 'Disable two-factor authentication (OTP) for a user';
    }

    public static function getArguments(): array
    {
        return ['email' => 'Email of the user'];
    }

    public static function getOptions(): array
    {
        return [];
    }
}
