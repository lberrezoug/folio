<?php

namespace App\Listeners;

use App\Enums\Role;
use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Support\Auth\DeviceRecognizer;
use App\Support\Locales;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Successful login (after MFA) from an unknown device: the user is
 * notified, and the owner too when it is the accountant.
 */
class SendNewDeviceAlert
{
    public function __construct(private DeviceRecognizer $devices) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $request = request();

        if (! $this->devices->register($user, $request)) {
            return;
        }

        $date = now()->timezone('Africa/Algiers')->format('d/m/Y H:i');
        $ip = $request->ip();
        // Attacker-controlled: one line, no control characters, bounded length.
        $agent = Str::limit(trim((string) preg_replace('/\p{C}+/u', ' ', (string) $request->userAgent())), 300);

        // Written for each recipient in their own language.
        $send = function (User $recipient) use ($user, $date, $ip, $agent): void {
            [$subject, $lines] = Locales::run($recipient->preferredLocale(), fn (): array => [
                __('mail.new_device.subject'),
                [
                    __('mail.new_device.intro'),
                    '',
                    __('mail.new_device.account', ['email' => $user->email]),
                    __('mail.new_device.date', ['date' => $date]),
                    __('mail.new_device.ip', ['ip' => $ip ?? __('mail.new_device.unknown')]),
                    __('mail.new_device.browser', ['browser' => $agent !== '' ? $agent : __('mail.new_device.unknown')]),
                    '',
                    __('mail.new_device.if_you'),
                    __('mail.new_device.otherwise'),
                ],
            ]);

            Mail::to($recipient->email)->queue(new SecurityAlertMail($subject, $lines));
        };

        $send($user);

        if ($user->role !== Role::Owner) {
            User::query()->where('role', Role::Owner->value)->each($send);
        }
    }
}
