<?php

namespace App\Core\Translation;

use App\Core\Session\Session;

/**
 * The current language (e.g. "fr"): pages (<html lang>, as the $lang view
 * variable), emails (Content-Language) and translations. It is kept in the
 * session; without one, it is the default ("language" parameter).
 */
final class Language
{
    public const DEFAULT = 'fr';

    /** Session key of the current language. */
    public const SESSION_KEY = 'language';

    private string $default;

    /** The language when there is no session to keep it. */
    private ?string $current = null;

    /**
     * @param \Closure(bool $start): ?Session|null $session gives the session: with
     *        false, only when one is already open (null otherwise), so that
     *        reading the language never starts one; with true, opening it
     */
    public function __construct(?string $default = null, private readonly ?\Closure $session = null)
    {
        $default = $default !== null && $default !== '' ? $default : self::DEFAULT;
        self::check($default);
        $this->default = $default;
    }

    public function get(): string
    {
        $stored = $this->session(false)?->get(self::SESSION_KEY);
        if (is_string($stored) && self::isTag($stored)) {
            return $stored;
        }

        return $this->current ?? $this->default;
    }

    /** @param string $code a language tag, e.g. "fr" or "fr-CA" */
    public function set(string $code): void
    {
        self::check($code);
        $this->current = $code;
        $this->session(true)?->set(self::SESSION_KEY, $code);
    }

    /** The current language, for the "lang" global view variable. */
    public function __invoke(): string
    {
        return $this->get();
    }

    private function session(bool $start): ?Session
    {
        return $this->session !== null ? ($this->session)($start) : null;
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
