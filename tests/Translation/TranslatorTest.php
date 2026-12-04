<?php

namespace App\Tests\Translation;

use App\Core\Session\Session;
use App\Core\Localization\Language;
use App\Core\Translation\Translator;
use PHPUnit\Framework\TestCase;

class TranslatorTest extends TestCase
{
    protected function setUp(): void
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', dirname(__DIR__, 2));
        }
    }

    public function testFrenchMessagesAndPlaceholders(): void
    {
        $translator = new Translator();
        self::assertSame('Se connecter', $translator->translate('Sign in'));
        self::assertSame('Nouveau mot de passe', $translator->translate('New password'));
        self::assertSame('L\'équipe Roller Les Loups', $translator->translate('Team {siteName}', [
            'siteName' => 'Roller Les Loups',
        ]));
        self::assertSame('An unknown message', $translator->translate('An unknown message'));
    }

    public function testFollowsTheCurrentLanguage(): void
    {
        $language = new Language($this->session(), 'fr');
        $translator = new Translator($language);
        self::assertSame('Se connecter', $translator->translate('Sign in'));

        // No English catalogue: the (English) keys are shown, without an error.
        $language->set('en');
        self::assertSame('Sign in', $translator->translate('Sign in'));
        self::assertSame('Sign in to Club', $translator->translate('Sign in to {name}', ['name' => 'Club']));

        $language->set('fr');
        self::assertSame('Se connecter', $translator->translate('Sign in'));
    }

    public function testFindsTheCatalogueOfARegionalOrGenericTag(): void
    {
        // "fr-CA" has no catalogue of its own: the French one (fr_FR) is used.
        self::assertSame('Se connecter', (new Translator(new Language($this->session(), 'fr-CA')))->translate('Sign in'));
        self::assertSame('Se connecter', (new Translator(new Language($this->session(), 'FR')))->translate('Sign in'));
    }

    public function testAForcedLocaleWinsOverTheLanguage(): void
    {
        $translator = new Translator(new Language($this->session(), 'en'));
        self::assertSame('Se connecter', $translator->translate('Sign in', [], null, 'fr_FR'));

        $translator->setLocale('fr_FR');
        self::assertSame('Se connecter', $translator->translate('Sign in'));

        $translator->setLocale('de_DE');
        self::assertSame('Sign in', $translator->translate('Sign in'));
    }

    public function testCatalogueCoversEveryLiteralTranslationKey(): void
    {
        $messages = require APP_DIR . '/translations/default.fr_FR.php';
        foreach (['src', 'views'] as $directory) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APP_DIR . '/' . $directory));
            foreach ($files as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all('/->translate\(\s*([\'"])(.*?)\1/s', file_get_contents($file->getPathname()), $matches);
                foreach ($matches[2] as $key) {
                    self::assertArrayHasKey($key, $messages, $file->getPathname());
                    self::assertNotSame('', $messages[$key], $key);
                    preg_match_all('/\{[^{}]+\}/', $key, $sourcePlaceholders);
                    preg_match_all('/\{[^{}]+\}/', $messages[$key], $translatedPlaceholders);
                    self::assertEqualsCanonicalizing($sourcePlaceholders[0], $translatedPlaceholders[0], $key);
                }
            }
        }
    }

    /** A session keeping its values in memory. */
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
