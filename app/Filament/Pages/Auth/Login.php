<?php

namespace App\Filament\Pages\Auth;

use App\Enums\Role;
use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Support\Auth\LoginLockout;
use App\Support\Locales;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Filament login with escalating lockout on top of Filament's limit of 5 attempts
 * per minute. Each lockout tier alerts the
 * owner by e-mail (at most 10 alerts per hour). No "Remember me" checkbox: a session
 * revoked from the sessions page must not reopen through the cookie.
 */
class Login extends BaseLogin
{
    public const FAILURE_ALERTS_LIMITER_KEY = 'login-failure-alerts';

    public const MAX_FAILURE_ALERTS_PER_HOUR = 10;

    public function getSubheading(): string
    {
        return __('login.subheading');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
        ]);
    }

    public function authenticate(): ?LoginResponse
    {
        $lockout = app(LoginLockout::class);
        $ip = (string) request()->ip();

        if (($seconds = $lockout->availableIn($ip)) > 0) {
            throw ValidationException::withMessages([
                'data.email' => __('auth.throttle', ['seconds' => $seconds]),
            ]);
        }

        try {
            $response = parent::authenticate();
        } catch (ValidationException $exception) {
            $lockedFor = $lockout->recordFailure($ip);

            if ($lockedFor > 0) {
                $this->alertOwners($ip, $lockout->failures($ip), $lockedFor);
            }

            throw $exception;
        }

        if ($response !== null) {
            $lockout->clear($ip);
        }

        return $response;
    }

    private function alertOwners(string $ip, int $failures, int $lockedFor): void
    {
        // An attack spread over many addresses must not flood the owner's
        // mailbox: past the cap, the lockout continues without an e-mail.
        if (RateLimiter::tooManyAttempts(self::FAILURE_ALERTS_LIMITER_KEY, self::MAX_FAILURE_ALERTS_PER_HOUR)) {
            return;
        }

        RateLimiter::hit(self::FAILURE_ALERTS_LIMITER_KEY, 3600);

        $attemptedEmail = $this->data['email'] ?? null;

        $lastAttempt = is_string($attemptedEmail) ? Str::limit(trim((string) preg_replace('/\p{C}+/u', ' ', $attemptedEmail)), 120) : null;
        $date = now()->timezone('Africa/Algiers')->format('d/m/Y H:i');

        // Each owner receives the alert in their own language.
        User::query()->where('role', Role::Owner->value)->each(function (User $owner) use ($ip, $failures, $lockedFor, $lastAttempt, $date): void {
            $locale = Locales::resolve($owner->locale);

            $lines = [
                __('login.alert.intro', [], $locale),
                '',
                __('login.alert.ip', ['ip' => $ip], $locale),
                __('login.alert.failures', ['count' => $failures], $locale),
                __('login.alert.last_identifier', ['identifier' => $lastAttempt ?? __('login.alert.none', [], $locale)], $locale),
                __('login.alert.date', ['date' => $date], $locale),
                __('login.alert.blocked', ['minutes' => intdiv($lockedFor, 60)], $locale),
                '',
                __('login.alert.advice', [], $locale),
            ];

            Mail::to($owner->email)->queue(new SecurityAlertMail(__('login.alert.subject', [], $locale), $lines));
        });
    }
}
