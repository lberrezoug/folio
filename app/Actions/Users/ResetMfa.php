<?php

namespace App\Actions\Users;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Takes every second-factor method away from an account (lost phone, unreachable mailbox): the sessions are
 * closed and the next sign-in goes through the mandatory setup again. Nothing secret enters the log.
 */
class ResetMfa
{
    public function handle(User $user, ?User $author): void
    {
        DB::transaction(function () use ($user, $author): void {
            $user->forceFill([
                'app_authentication_secret' => null,
                'app_authentication_recovery_codes' => null,
                'has_email_authentication' => false,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('sessions')->where('user_id', $user->id)->delete();

            $log = activity('security')
                ->performedOn($user)
                ->event('updated')
                ->withProperties(['utilisateur' => $user->email, 'par' => $author instanceof User ? $author->email : 'console']);

            if ($author instanceof User) {
                $log->causedBy($author);
            }

            $log->log('Double authentification réinitialisée');
        });

        // Whoever resets it, the account itself is told, once the reset is committed.
        DB::afterCommit(function () use ($user): void {
            [$subject, $lines] = Locales::run($user->preferredLocale(), fn (): array => [
                __('mail.mfa_reset_user.subject'),
                [
                    __('mail.mfa_reset_user.body', ['email' => $user->email]),
                    __('mail.mfa_reset_user.date', ['date' => now()->timezone('Africa/Algiers')->format('d/m/Y H:i')]),
                    '',
                    __('mail.mfa_reset_user.otherwise'),
                ],
            ]);

            Mail::to($user->email)->queue(new SecurityAlertMail($subject, $lines));
        });
    }
}
