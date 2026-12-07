<?php

use App\Support\Help\HelpCatalog;
use App\Support\Locales;
use Illuminate\Support\Arr;

/**
 * Every language of config/locales.php has every file and key of the default language,
 * so adding a language (Arabic...) fails here until it is complete.
 */
/**
 * Datasets run before the application boots: read the registry file itself.
 *
 * @return list<string>
 */
function i18nLocales(): array
{
    return array_keys((require dirname(__DIR__, 3).'/config/locales.php')['available']);
}

function i18nKeys(string $locale): array
{
    $keys = [];

    foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
        $group = basename($file, '.php');
        $lines = require $file;

        foreach (array_keys(Arr::dot(is_array($lines) ? $lines : [])) as $key) {
            $keys[] = $group.'.'.$key;
        }
    }

    sort($keys);

    return $keys;
}

it('declares the default language among the available ones', function () {
    expect(Locales::codes())->toContain(Locales::default());
});

it('has every translation key of the default language in every language', function (string $locale) {
    $missing = array_values(array_diff(i18nKeys(Locales::default()), i18nKeys($locale)));
    $extra = array_values(array_diff(i18nKeys($locale), i18nKeys(Locales::default())));

    expect($missing)->toBe([], "Missing in {$locale}: ".implode(', ', array_slice($missing, 0, 20)))
        ->and($extra)->toBe([], "Unknown in {$locale}: ".implode(', ', array_slice($extra, 0, 20)));
})->with(i18nLocales());

it('ships the help of every topic in every language', function (string $locale) {
    foreach (HelpCatalog::ids() as $id) {
        expect(is_file(HelpCatalog::path($locale, $id)))
            ->toBe(is_file(HelpCatalog::path(Locales::default(), $id)), "{$locale}: {$id}");
    }
})->with(i18nLocales());
