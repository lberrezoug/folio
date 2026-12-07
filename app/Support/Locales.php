<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Interface languages declared in config/locales.php.
 */
final class Locales
{
    /** Language of the client document being rendered, if any. */
    private static ?string $documentLocale = null;

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys((array) config('locales.available', []));
    }

    public static function default(): string
    {
        return (string) config('locales.default', 'fr');
    }

    /**
     * Default language of the documents and e-mails sent to clients (config locales.documents),
     * used when neither the document nor the client has one.
     */
    public static function documents(): string
    {
        return (string) config('locales.documents', 'fr');
    }

    /**
     * Runs a callback in a client document language (default: the documents default),
     * then restores the interface language.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function forDocuments(callable $callback, ?string $locale = null): mixed
    {
        // Without an explicit language, a nested call keeps the language of the document
        // being rendered (labels built deep inside a template context, for instance).
        $locale = $locale !== null ? self::forClient($locale) : (self::$documentLocale ?? self::forClient());
        $previous = self::$documentLocale;
        self::$documentLocale = $locale;

        try {
            return self::run($locale, $callback);
        } finally {
            self::$documentLocale = $previous;
        }
    }

    /**
     * First supported language among the candidates (document, contact, company...),
     * else the documents default.
     */
    public static function forClient(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (self::isSupported($candidate)) {
                return (string) $candidate;
            }
        }

        return self::resolve(self::documents());
    }

    /**
     * Runs a callback in a given language (e.g. a message written for each recipient in their
     * own language), then restores the current one, even when the callback fails.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(string $locale, callable $callback): mixed
    {
        $previous = app()->getLocale();
        $previousCarbon = Carbon::getLocale();
        $locale = self::resolve($locale);
        app()->setLocale($locale);
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
            Carbon::setLocale($previousCarbon);
            CarbonImmutable::setLocale($previousCarbon);
        }
    }

    public static function isSupported(?string $code): bool
    {
        return $code !== null && in_array($code, self::codes(), true);
    }

    /**
     * A supported language, or the default one.
     */
    public static function resolve(?string $code): string
    {
        return self::isSupported($code) ? (string) $code : self::default();
    }

    /**
     * code => label in its own language, for language pickers.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach ((array) config('locales.available', []) as $code => $locale) {
            $options[(string) $code] = (string) ($locale['label'] ?? $code);
        }

        return $options;
    }

    public static function direction(string $code): string
    {
        return config('locales.available.'.$code.'.dir') === 'rtl' ? 'rtl' : 'ltr';
    }
}
