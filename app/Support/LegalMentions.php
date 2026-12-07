<?php

namespace App\Support;

use Brick\Math\BigNumber;

/**
 * Algerian legal mentions of client documents (lang client_documents.legal). They are
 * always printed in French; on a document in another language, the translation follows.
 * Call inside Locales::forDocuments(): the current language is the document's.
 */
final class LegalMentions
{
    /**
     * @return array{text: string, translation: string|null}
     */
    public static function line(string $key): array
    {
        return self::pair('client_documents.legal.'.$key, [], []);
    }

    /**
     * "Arretee la presente facture a la somme de : ..." with the amount in words in each language.
     *
     * @return array{text: string, translation: string|null}
     */
    public static function amount(string $key, BigNumber|string|int $amount): array
    {
        $locale = app()->getLocale();

        return self::pair(
            'client_documents.legal.'.$key,
            ['amount' => AmountInWords::dinars($amount)],
            ['amount' => AmountInWords::in($locale, $amount)],
        );
    }

    /**
     * @param  array<string, string>  $french
     * @param  array<string, string>  $translated
     * @return array{text: string, translation: string|null}
     */
    private static function pair(string $key, array $french, array $translated): array
    {
        $locale = app()->getLocale();

        return [
            'text' => (string) trans($key, $french, 'fr'),
            'translation' => $locale === 'fr' ? null : (string) trans($key, $translated, $locale),
        ];
    }
}
