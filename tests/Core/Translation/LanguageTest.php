<?php

namespace App\Tests\Core\Translation;

use App\Core\Di\Container;
use App\Core\Session\Session;
use App\Core\Translation\Language;
use App\Core\Translation\LanguageFactory;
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

    public function testKeepsTheLanguageInTheSession(): void
    {
        $session = $this->session();
        $language = new Language('fr', fn (bool $start) => $session);

        $language->set('en');
        self::assertSame('en', $session->get(Language::SESSION_KEY));

        // The next request: a new service, the same session.
        self::assertSame('en', (new Language('fr', fn (bool $start) => $session))->get());
    }

    public function testReadingDoesNotStartASession(): void
    {
        $session = $this->session();
        $starts = [];
        $language = new Language('fr', function (bool $start) use ($session, &$starts): ?Session {
            $starts[] = $start;

            return $start ? $session : null; // no session open yet
        });

        self::assertSame('fr', $language->get());
        $language->set('de');
        self::assertSame([false, true], $starts);
        self::assertSame('de', $session->get(Language::SESSION_KEY));
        // Kept for this request even though the session is not readable yet.
        self::assertSame('de', $language->get());
    }

    public function testIgnoresAnInvalidStoredLanguage(): void
    {
        $session = $this->session();
        $session->set(Language::SESSION_KEY, '"><script>');

        self::assertSame('fr', (new Language('fr', fn (bool $start) => $session))->get());
    }

    public function testTheFactoryOnlyReadsAnOpenSession(): void
    {
        // No PHP session is open in the tests: reading must not fetch (start) it.
        $container = $this->createMock(Container::class);
        $container->method('has')->with('session')->willReturn(true);
        $container->expects(self::never())->method('get');

        self::assertSame('it', LanguageFactory::create('it', $container)->get());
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

    private function session(): Session
    {
        $values = [];
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(function (string $key, $default = null) use (&$values) {
            return $values[$key] ?? $default;
        });
        $session->method('set')->willReturnCallback(function (string $key, $value) use (&$values): void {
            $values[$key] = $value;
        });

        return $session;
    }
}
