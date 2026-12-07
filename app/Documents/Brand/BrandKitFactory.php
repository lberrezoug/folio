<?php

namespace App\Documents\Brand;

use App\Enums\DocumentTheme;
use App\Settings\IdentitySettings;
use App\Support\Branding\PanelBranding;

/**
 * Reads the brand kit from the identity settings. Any dubious value falls back to a safe default.
 */
final class BrandKitFactory
{
    public const DEFAULT_PRIMARY = '#14213D';

    public const DEFAULT_ACCENT = '#B4622D';

    public function __construct(
        private readonly IdentitySettings $identity,
        private readonly PanelBranding $branding,
    ) {}

    public function make(): BrandKit
    {
        $identity = $this->identity;
        $accent = ColorMix::isHex($identity->accent_color) ? $identity->accent_color : self::DEFAULT_ACCENT;
        $holder = trim(($identity->first_name ?? '').' '.mb_strtoupper($identity->last_name ?? ''));
        $activity = (string) $identity->displayActivity();

        return new BrandKit(
            theme: DocumentTheme::tryFrom($identity->document_theme) ?? DocumentTheme::Cabinet,
            primary: ColorMix::isHex($identity->primary_color) ? $identity->primary_color : self::DEFAULT_PRIMARY,
            accent: $accent,
            soft: ColorMix::tint($accent, 0.9),
            logo: $this->logoDataUri(dark: false),
            logoOnDark: $this->logoDataUri(dark: true),
            monogram: $this->monogram(),
            holderName: $holder,
            identityName: $identity->headerName(),
            activity: $activity,
            contactLine: self::join([$identity->address, $identity->phone, $identity->email, $identity->website]),
            legalLine: self::join([
                filled($identity->ae_card_number) ? __('client_documents.common.ae_card', ['number' => (string) $identity->ae_card_number]) : null,
                filled($identity->nif) ? "NIF {$identity->nif}" : null,
            ]),
            footerText: filled($identity->footer_text)
                ? (string) $identity->footer_text
                : self::join([$holder.(filled($activity) ? ' — '.$activity : ''), $identity->email]),
            legalMentions: (string) $identity->legal_mentions,
        );
    }

    private function monogram(): string
    {
        $initials = mb_strtoupper(mb_substr((string) $this->identity->first_name, 0, 1).mb_substr((string) $this->identity->last_name, 0, 1));

        return $initials !== '' ? $initials : '—';
    }

    /**
     * Logo as a data URI. Same rules as the panel logo: file from the brand kit
     * folder only, PNG, JPG or sanitized SVG.
     */
    private function logoDataUri(bool $dark): ?string
    {
        $path = $this->branding->validPath($dark);
        $content = $path !== null ? $this->branding->content($path) : null;

        return $content !== null ? "data:{$content['mime']};base64,".base64_encode($content['body']) : null;
    }

    /**
     * @param  array<int, string|null>  $parts
     */
    private static function join(array $parts): string
    {
        return implode(' · ', array_filter($parts, fn (?string $part): bool => filled($part)));
    }
}
