<?php

namespace App\Core\Translation;

use App\Core\Localization\Language;

class Translator
{
    /** A locale forced with setLocale(); otherwise the current language decides. */
    private ?string $locale = null;

    private array $messages = [];

    /** @var array<string, ?string> catalogue locale of a domain and language tag */
    private array $resolved = [];

    public function __construct(private readonly ?Language $language = null)
    {
    }

    /** Forces a locale (e.g. "fr_FR") instead of following the current language. */
    public function setLocale(string $locale)
    {
        $this->locale = $locale;
    }

    public function translate(string $key, array $vars = [], ?string $domain = null, ?string $locale = null)
    {
        $domain = $domain ?? 'default';
        $locale = $locale ?? $this->locale ?? $this->resolveLocale($domain, $this->language?->get() ?? Language::DEFAULT);
        $message = $key;
        if ($locale !== null) {
            $this->loadDomain($domain, $locale);
            $message = $this->messages[$domain][$locale][$key] ?? $key;
        }

        return $this->format($message, $vars);
    }

    /**
     * The catalogue of a language tag: the exact one ("fr-CA" → fr_CA), else
     * the language's ("fr"), else one of its regions ("fr" → fr_FR); null when
     * there is none: the keys are shown as they are.
     */
    private function resolveLocale(string $domain, string $tag): ?string
    {
        if (!array_key_exists("$domain|$tag", $this->resolved)) {
            $exact = str_replace('-', '_', $tag);
            $primary = strtolower(explode('-', $tag)[0]);
            $candidates = [$exact, $primary];
            $regions = glob(APP_DIR . "/translations/{$domain}.{$primary}_*.php") ?: [];
            sort($regions);
            foreach ($regions as $file) {
                $candidates[] = substr(basename($file, '.php'), strlen($domain) + 1);
            }
            $this->resolved["$domain|$tag"] = null;
            foreach ($candidates as $candidate) {
                if (is_file($this->path($domain, $candidate))) {
                    $this->resolved["$domain|$tag"] = $candidate;
                    break;
                }
            }
        }

        return $this->resolved["$domain|$tag"];
    }

    private function format($message, array $vars)
    {
        $formattedParams = [];
        foreach ($vars as $key => $value) {
            $formattedParams['{' . $key . '}'] = $value;
        }
        return strtr($message, $formattedParams);
    }

    private function loadDomain(string $domain, string $locale)
    {
        if (!isset($this->messages[$domain][$locale])) {
            $path = $this->path($domain, $locale);
            $this->messages[$domain][$locale] = is_file($path) ? require $path : [];
        }
    }

    private function path(string $domain, string $locale): string
    {
        return APP_DIR . "/translations/{$domain}.{$locale}.php";
    }
}
