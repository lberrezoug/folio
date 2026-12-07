<?php

namespace App\Settings;

use App\Support\Activities\ActivityCatalog;
use Spatie\LaravelSettings\Settings;

/**
 * Identity of the self-employed entrepreneur, reused on quotes, invoices and contracts.
 */
class IdentitySettings extends Settings
{
    public ?string $first_name;

    public ?string $last_name;

    /** Activity shown on documents (free text); empty = label of the main activity. */
    public ?string $activity;

    /** ANAE code of the main activity (App\Support\Activities\ActivityCatalog). */
    public ?string $main_activity;

    /**
     * ANAE codes of the secondary activities (at most ActivityCatalog::MAX_SECONDARY).
     *
     * @phpstan-var list<string>
     */
    public array $secondary_activities;

    public ?string $address;

    public ?string $phone;

    public ?string $email;

    public ?string $website;

    public ?string $ae_card_number;

    public ?string $nif;

    public ?string $bank_name;

    public ?string $rib;

    /** Path on the private `local` disk. */
    public ?string $logo_path;

    /** Logo version for the panel's dark mode (optional), same disk. */
    public ?string $logo_dark_path;

    /** Browser tab icon (optional), same disk; the logo is used when empty. */
    public ?string $favicon_path;

    /** First line of the document header; null or blank: the first and last name. */
    public ?string $display_name;

    /** Stamp and/or signature image (one PNG, transparent background), same disk; empty = none. */
    public ?string $stamp_path;

    public string $primary_color;

    /** Accent color of multi-page documents (#rrggbb). */
    public string $accent_color;

    /** Theme of multi-page documents: value of App\Enums\DocumentTheme. */
    public string $document_theme;

    /** Document footer; empty = name, activity and e-mail. */
    public ?string $footer_text;

    /** Additional legal notices, repeated at the end of the document. */
    public ?string $legal_mentions;

    /**
     * Activity printed on documents: the free text, or else the label of the main activity
     * in the current language (callers render documents inside Locales::forDocuments()).
     */
    /**
     * First line of the header of the documents: the chosen name, else first name and LAST NAME.
     */
    public function headerName(): string
    {
        $chosen = trim((string) $this->display_name);

        return $chosen !== '' ? $chosen : trim(($this->first_name ?? '').' '.mb_strtoupper($this->last_name ?? ''));
    }

    public function displayActivity(): ?string
    {
        if (filled($this->activity)) {
            return $this->activity;
        }

        return ActivityCatalog::label($this->main_activity);
    }

    /**
     * Main activity first, then the secondary ones, unknown codes dropped.
     *
     * @return list<string>
     */
    public function activityCodes(): array
    {
        $codes = [$this->main_activity, ...$this->secondary_activities];

        return array_values(array_unique(array_filter($codes, fn (mixed $code): bool => is_string($code) && ActivityCatalog::exists($code))));
    }

    public static function group(): string
    {
        return 'identity';
    }

    /**
     * @return list<string>
     */
    public static function encrypted(): array
    {
        return ['nif', 'rib'];
    }
}
