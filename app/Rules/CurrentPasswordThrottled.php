<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Password asked again before a sensitive action (export, anonymization,
 * session revocation). Five attempts per minute and per user; each
 * failure is noted in the log, without the entered value.
 */
class CurrentPasswordThrottled implements ValidationRule
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            $fail('Session expirée : reconnectez-vous.');

            return;
        }

        $key = self::key($user);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $fail('Trop d\'essais. Réessayez dans '.RateLimiter::availableIn($key).' s.');

            return;
        }

        if (! is_string($value) || ! Hash::check($value, $user->password)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            activity('security')
                ->causedBy($user)
                ->event('failed')
                ->log('Mot de passe redemandé : échec');

            $fail('Mot de passe incorrect.');

            return;
        }

        RateLimiter::clear($key);
    }

    public static function key(User $user): string
    {
        return 'password-confirm:'.$user->id;
    }
}
