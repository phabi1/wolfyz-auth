<?php

namespace App\Tests\Auth;

use App\Auth\Email\ClubContact;
use App\Core\Config\Parameters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClubContactTest extends TestCase
{
    public static function parameters(): array
    {
        return [
            'contact' => [['contact' => ['email' => 'contact@club.example'], 'mail' => ['from' => ['email' => 'noreply@club.example']]], 'contact@club.example'],
            'empty contact: the sender' => [['contact' => ['email' => ''], 'mail' => ['from' => ['email' => 'noreply@club.example']]], 'noreply@club.example'],
            'no contact key: the sender' => [['mail' => ['from' => ['email' => 'noreply@club.example']]], 'noreply@club.example'],
            'invalid contact' => [['contact' => ['email' => 'not an email']], null],
            'nothing' => [[], null],
        ];
    }

    #[DataProvider('parameters')]
    public function testResolvesTheAddress(array $parameters, ?string $expected): void
    {
        $contact = new ClubContact(new Parameters($parameters));
        self::assertSame($expected, $contact->email());
        self::assertSame($expected === null ? [] : ['reply_to' => ['email' => $expected]], $contact->replyToOptions());
    }
}
