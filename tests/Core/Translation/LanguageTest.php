<?php

namespace App\Tests\Core\Translation;

use App\Core\Translation\Language;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    public function testDefaultsToFrench(): void
    {
        self::assertSame('fr', (new Language())->get());
        self::assertSame('fr', (new Language(''))->get());
        self::assertSame('fr', (new Language(null))());
    }

    public function testHoldsTheCurrentLanguage(): void
    {
        $language = new Language('en');
        self::assertSame('en', $language->get());

        $language->set('fr-CA');
        self::assertSame('fr-CA', $language->get());
        self::assertSame('fr-CA', $language());
    }

    public static function invalidTags(): array
    {
        return [['f'], ['français'], ['fr_FR'], ['en '], ['<b>'], ['fr-'], ['"><script>']];
    }

    #[DataProvider('invalidTags')]
    public function testRejectsWhatIsNotALanguageTag(string $code): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Language())->set($code);
    }
}
