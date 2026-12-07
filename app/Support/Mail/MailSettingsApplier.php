<?php

namespace App\Support\Mail;

use App\Settings\MailSettings;
use Illuminate\Database\QueryException;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Log;
use Spatie\LaravelSettings\Exceptions\MissingSettings;
use Throwable;

/**
 * Applies the SMTP account of MailSettings to the mail configuration. Called when
 * the mail manager is first resolved (web requests and queued jobs alike) and
 * before sending a test e-mail. Without a configured account, .env stays in force.
 */
final class MailSettingsApplier
{
    public function apply(): void
    {
        try {
            $settings = app(MailSettings::class);
            $configured = $settings->isConfigured();
            $password = $settings->password;
        } catch (MissingSettings|QueryException) {
            // Fresh install before the settings migration: keep .env.
            return;
        } catch (Throwable $exception) {
            // E.g. the stored password no longer decrypts (APP_KEY changed): keep .env
            // so that the page stays usable to enter the account again. No secret logged.
            Log::warning('SMTP settings ignored: '.$exception::class);

            return;
        }

        if (! $configured) {
            return;
        }

        /** @var array<string, mixed> $smtp */
        $smtp = (array) config('mail.mailers.smtp', []);

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                ...$smtp,
                'transport' => 'smtp',
                'scheme' => $settings->encryption === 'ssl' ? 'smtps' : 'smtp',
                'host' => $settings->host,
                'port' => $settings->port,
                'username' => $settings->username,
                'password' => $password,
                // STARTTLS is mandatory: never send credentials in clear if the server
                // (or someone on the path) does not offer TLS. Implicit TLS for "ssl".
                'require_tls' => $settings->encryption === 'tls',
            ],
            'mail.from' => [
                'address' => $settings->from_address,
                'name' => filled($settings->from_name) ? $settings->from_name : config('app.name'),
            ],
        ]);

        // A mailer built before this call keeps the old transport: drop it.
        if (app()->resolved('mail.manager')) {
            app(MailManager::class)->purge('smtp');
        }
    }
}
