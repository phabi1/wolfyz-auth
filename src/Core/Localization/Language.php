<?php

namespace App\Core\Localization;

use App\Core\Session\Session;

/**
 * The current language (e.g. "fr"): pages (<html lang>, as the $lang view
 * variable), emails (Content-Language) and translations. It is kept in the
 * session; until it is set, it is the default ("language" parameter).
 */
final class Language
{
    public const DEFAULT = 'fr';

    /** Session key of the current language. */
    public const SESSION_KEY = 'language';

    private string $default;

    public function __construct(private readonly Session $session, ?string $default = null)
    {
        $default = $default !== null && $default !== '' ? $default : self::DEFAULT;
        self::check($default);
        $this->default = $default;
    }

    public function get(): string
    {
        $stored = $this->session->get(self::SESSION_KEY);
        if (is_string($stored) && self::isTag($stored)) {
            return $stored;
        }

        return $this->default;
    }

    /** @param string $code a language tag, e.g. "fr" or "fr-CA" */
    public function set(string $code): void
    {
        self::check($code);
        $this->session->set(self::SESSION_KEY, $code);
    }

    /** The current language, for the "lang" global view variable. */
    public function __invoke(): string
    {
        return $this->get();
    }

    private static function isTag(string $code): bool
    {
        return (bool) preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $code);
    }

    private static function check(string $code): void
    {
        if (!self::isTag($code)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a language tag.', $code));
        }
    }
}
