<?php

namespace App\Support\Crm;

use Illuminate\Support\Str;

/**
 * Blind index of e-mail addresses. Contact e-mails are encrypted (randomised),
 * so they cannot be searched; this keyed HMAC of the normalised address can.
 * The key derives from APP_KEY: after a key rotation, run
 * `php artisan folio:contacts:reindex-emails`.
 */
final class EmailIndex
{
    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', self::normalize($email), self::key());
    }

    public static function hashOrNull(?string $email): ?string
    {
        return blank($email) ? null : self::hash((string) $email);
    }

    private static function key(): string
    {
        $appKey = (string) config('app.key');

        if (str_starts_with($appKey, 'base64:')) {
            $appKey = (string) base64_decode(substr($appKey, 7), true);
        }

        return hash_hmac('sha256', 'folio-email-index', $appKey, true);
    }
}
