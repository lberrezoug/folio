<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * IMAP mailbox read every 5 minutes for inbound requests (Settings > E-mail
 * entrant). By default the SMTP account of MailSettings is reused (same
 * mailbox, folio@): only the IMAP host/port may differ.
 */
class InboundMailSettings extends Settings
{
    public bool $enabled;

    public bool $use_smtp_account;

    public ?string $host;

    public int $port;

    public ?string $username;

    public ?string $password;

    public string $folder;

    public string $processed_folder;

    /**
     * Website forms recognised by sender and/or subject, with their own labels
     * ("Libelle = champ" lines). Optional: most forms are detected anyway.
     *
     * Raw stored value; formSources() gives the normalised shape.
     *
     * @phpstan-var array<int, mixed>
     */
    public array $form_sources;

    public static function group(): string
    {
        return 'inbound_mail';
    }

    /**
     * @return list<string>
     */
    public static function encrypted(): array
    {
        return ['password'];
    }

    /**
     * Host, username and password actually used (own fields or the SMTP account).
     *
     * @return array{host: string|null, username: string|null, password: string|null}
     */
    public function credentials(): array
    {
        if ($this->use_smtp_account) {
            $smtp = app(MailSettings::class);

            return [
                'host' => filled($this->host) ? $this->host : $smtp->host,
                'username' => $smtp->username,
                'password' => $smtp->password,
            ];
        }

        return ['host' => $this->host, 'username' => $this->username, 'password' => $this->password];
    }

    /**
     * @return list<array{name: string, sender: string|null, subject: string|null, labels: string|null}>
     */
    public function formSources(): array
    {
        return array_values(array_map(fn (mixed $source): array => [
            'name' => (string) (is_array($source) ? ($source['name'] ?? '') : ''),
            'sender' => is_array($source) && filled($source['sender'] ?? null) ? (string) $source['sender'] : null,
            'subject' => is_array($source) && filled($source['subject'] ?? null) ? (string) $source['subject'] : null,
            'labels' => is_array($source) && filled($source['labels'] ?? null) ? (string) $source['labels'] : null,
        ], $this->form_sources));
    }

    public function isConfigured(): bool
    {
        $credentials = $this->credentials();

        return $this->enabled && filled($credentials['host']) && filled($credentials['username']) && filled($credentials['password']);
    }
}
