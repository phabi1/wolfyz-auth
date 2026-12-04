<?php

namespace App\Core\Translation;

/**
 * The current language (e.g. "fr"), from the "language" parameter: pages
 * (<html lang>, as the $lang view variable) and emails (Content-Language).
 */
final class Language
{
    public const DEFAULT = 'fr';

    private string $code;

    public function __construct(?string $code = null)
    {
        $this->set($code !== null && $code !== '' ? $code : self::DEFAULT);
    }

    public function get(): string
    {
        return $this->code;
    }

    /** @param string $code a language tag, e.g. "fr" or "fr-CA" */
    public function set(string $code): void
    {
        if (!preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $code)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a language tag.', $code));
        }
        $this->code = $code;
    }

    /** The current language, for the "lang" global view variable. */
    public function __invoke(): string
    {
        return $this->code;
    }
}
