<?php

namespace App\Support\Auth;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Facades\Mail;

/**
 * A second-factor method turned on or off: written to the security log (never a code or a secret) and the
 * account is told by e-mail, in its own language.
 */
class MfaChangeNotifier
{
    public function emailMethodChanged(User $user, bool $enabled): void
    {
        activity('security')
            ->causedBy($user)
            ->performedOn($user)
            ->event('updated')
            ->withProperties(['methode' => 'e-mail', 'active' => $enabled])
            ->log($enabled ? 'Code par e-mail activé' : 'Code par e-mail désactivé');

        $date = now()->timezone('Africa/Algiers')->format('d/m/Y H:i');

        [$subject, $lines] = Locales::run($user->preferredLocale(), fn (): array => [
            __($enabled ? 'mail.mfa_email.subject_on' : 'mail.mfa_email.subject_off'),
            [
                __($enabled ? 'mail.mfa_email.on' : 'mail.mfa_email.off', ['email' => $user->email]),
                __('mail.mfa_email.date', ['date' => $date]),
                '',
                __('mail.mfa_email.otherwise'),
            ],
        ]);

        Mail::to($user->email)->queue(new SecurityAlertMail($subject, $lines));
    }
}
