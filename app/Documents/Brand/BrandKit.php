<?php

namespace App\Documents\Brand;

use App\Enums\DocumentTheme;

/**
 * Brand kit frozen for a render: theme, colors, logo, identity and legal notices.
 * All colors are validated (#rrggbb): they may end up in CSS.
 */
final readonly class BrandKit
{
    public function __construct(
        public DocumentTheme $theme,
        public string $primary,
        public string $accent,
        public string $soft,
        public ?string $logo,
        public ?string $logoOnDark,
        public string $monogram,
        public string $holderName,
        public string $identityName,
        public string $activity,
        public string $contactLine,
        public string $legalLine,
        public string $footerText,
        public string $legalMentions,
    ) {}

    /**
     * The same brand kit without a logo image: the monogram takes over.
     */
    public function withoutLogos(): self
    {
        return new self(...[...get_object_vars($this), 'logo' => null, 'logoOnDark' => null]);
    }

    public function hasLogo(): bool
    {
        return $this->logo !== null || $this->logoOnDark !== null;
    }
}
