<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * SMTP account entered by the owner in Settings > E-mail. While it is not
 * configured, the MAIL_* values of .env apply (Mailpit in development).
 */
class MailSettings extends Settings
{
    public ?string $host;

    public int $port;

    /** "tls" (STARTTLS, usually 587) or "ssl" (implicit TLS, usually 465). */
    public string $encryption;

    public ?string $username;

    public ?string $password;

    public ?string $from_address;

    public ?string $from_name;

    public static function group(): string
    {
        return 'mail';
    }

    /**
     * @return list<string>
     */
    public static function encrypted(): array
    {
        return ['password'];
    }

    public function isConfigured(): bool
    {
        return filled($this->host) && filled($this->from_address);
    }
}
