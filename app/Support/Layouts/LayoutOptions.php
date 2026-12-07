<?php

namespace App\Support\Layouts;

use App\Enums\PdfFont;
use App\Support\PlainText;

/**
 * Presentation choices of a document layout. Some values end up in the CSS of the PDF,
 * so only closed lists are accepted: anything else falls back to the default.
 * No option hides billed information or a legal mention: the name, the card number and the
 * tax number are always printed, only their label can be reworded.
 */
final readonly class LayoutOptions
{
    public const LOGO_POSITIONS = ['left', 'center', 'right'];

    /** "auto" leaves the choice to the style. */
    public const ALIGNMENTS = ['auto', 'left', 'center', 'right'];

    public const CLIENT_POSITIONS = ['auto', 'left', 'right'];

    public const CLIENT_LABELS = ['client', 'recipient', 'addressee', 'none'];

    /** Where the legal mentions, with the amount in words, sit relative to the total. */
    public const WORDS_POSITIONS = ['auto', 'beside', 'below'];

    public const TERMS_ORDERS = ['mentions_first', 'payment_first'];

    public const LOGO_SIZES = ['small', 'medium', 'large'];

    /** Where the stamp and signature image is printed, at the end of the document; "none" prints nothing. */
    public const STAMP_POSITIONS = ['none', 'left', 'center', 'right'];

    public const STAMP_SIZES = ['small', 'medium', 'large'];

    /** Text size and line spacing of the identity block of the header; the defaults are "small" and "tight". */
    public const IDENTITY_SIZES = ['normal', 'small', 'smaller'];

    public const IDENTITY_SPACINGS = ['normal', 'compact', 'tight'];

    /** Vertical alignment of the logo against the identity block. */
    public const LOGO_VERTICALS = ['top', 'middle'];

    /** "auto" shows a table in the styles built around it. */
    public const DATES_TABLES = ['auto', 'yes', 'no'];

    public const TEXT_SIZES = ['normal', 'small', 'large'];

    public const MARGINS = ['normal', 'narrow', 'wide'];

    public const SPACINGS = ['normal', 'compact', 'airy'];

    /** Width of the description column of the line table; "auto" follows the content. */
    public const DESCRIPTION_WIDTHS = ['auto', 'narrow', 'medium', 'wide'];

    public const FOOTER_MAX_LENGTH = 200;

    /** Longest custom label printed before an identity value in the header. */
    public const LABEL_MAX_LENGTH = 40;

    public function __construct(
        /** #rrggbb, null = primary color of the identity settings. */
        public ?string $color = null,
        public string $logoPosition = 'left',
        public string $logoSize = 'medium',
        public bool $lineNumbers = true,
        public bool $signatureBox = true,
        /** Plain text repeated at the bottom of each page. */
        public ?string $footer = null,
        /** Null = fonts of the document settings. */
        public ?PdfFont $bodyFont = null,
        public ?PdfFont $headingFont = null,
        public string $detailsAlign = 'auto',
        public string $titleAlign = 'auto',
        public string $clientPosition = 'auto',
        public string $datesAlign = 'auto',
        /** False: the number is printed with the dates instead. */
        public bool $titleNumber = true,
        public string $clientLabel = 'client',
        public string $datesTable = 'auto',
        public string $wordsPosition = 'auto',
        public string $termsOrder = 'mentions_first',
        public string $textSize = 'normal',
        public string $margins = 'normal',
        public string $spacing = 'normal',
        public string $descriptionWidth = 'auto',
        public bool $showActivity = true,
        public bool $showAddress = true,
        public bool $showPhone = true,
        public bool $showEmail = true,
        public bool $showWebsite = true,
        public ?string $labelAeCard = null,
        public ?string $labelNif = null,
        public ?string $labelPhone = null,
        public ?string $labelEmail = null,
        public ?string $labelWebsite = null,
        public string $stampPosition = 'none',
        public string $stampSize = 'medium',
        public string $identitySize = 'small',
        public string $identitySpacing = 'tight',
        public string $logoVertical = 'top',
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $color = $data['color'] ?? null;
        $footer = is_string($data['footer'] ?? null) ? trim($data['footer']) : '';

        return new self(
            color: is_string($color) && preg_match('/^#[0-9a-fA-F]{6}\z/', $color) === 1 ? $color : null,
            logoPosition: self::oneOf($data['logo_position'] ?? null, self::LOGO_POSITIONS, 'left'),
            logoSize: self::oneOf($data['logo_size'] ?? null, self::LOGO_SIZES, 'medium'),
            lineNumbers: is_bool($data['line_numbers'] ?? null) ? $data['line_numbers'] : true,
            signatureBox: is_bool($data['signature_box'] ?? null) ? $data['signature_box'] : true,
            footer: $footer === '' ? null : mb_substr($footer, 0, self::FOOTER_MAX_LENGTH),
            bodyFont: self::font($data['body_font'] ?? null),
            headingFont: self::font($data['heading_font'] ?? null),
            detailsAlign: self::oneOf($data['details_align'] ?? null, self::ALIGNMENTS, 'auto'),
            titleAlign: self::oneOf($data['title_align'] ?? null, self::ALIGNMENTS, 'auto'),
            clientPosition: self::oneOf($data['client_position'] ?? null, self::CLIENT_POSITIONS, 'auto'),
            datesAlign: self::oneOf($data['dates_align'] ?? null, self::ALIGNMENTS, 'auto'),
            titleNumber: is_bool($data['title_number'] ?? null) ? $data['title_number'] : true,
            clientLabel: self::oneOf($data['client_label'] ?? null, self::CLIENT_LABELS, 'client'),
            datesTable: self::oneOf($data['dates_table'] ?? null, self::DATES_TABLES, 'auto'),
            wordsPosition: self::oneOf($data['words_position'] ?? null, self::WORDS_POSITIONS, 'auto'),
            termsOrder: self::oneOf($data['terms_order'] ?? null, self::TERMS_ORDERS, 'mentions_first'),
            textSize: self::oneOf($data['text_size'] ?? null, self::TEXT_SIZES, 'normal'),
            margins: self::oneOf($data['margins'] ?? null, self::MARGINS, 'normal'),
            spacing: self::oneOf($data['spacing'] ?? null, self::SPACINGS, 'normal'),
            descriptionWidth: self::oneOf($data['description_width'] ?? null, self::DESCRIPTION_WIDTHS, 'auto'),
            showActivity: is_bool($data['show_activity'] ?? null) ? $data['show_activity'] : true,
            showAddress: is_bool($data['show_address'] ?? null) ? $data['show_address'] : true,
            showPhone: is_bool($data['show_phone'] ?? null) ? $data['show_phone'] : true,
            showEmail: is_bool($data['show_email'] ?? null) ? $data['show_email'] : true,
            showWebsite: is_bool($data['show_website'] ?? null) ? $data['show_website'] : true,
            labelAeCard: self::label($data['label_ae_card'] ?? null),
            labelNif: self::label($data['label_nif'] ?? null),
            labelPhone: self::label($data['label_phone'] ?? null),
            labelEmail: self::label($data['label_email'] ?? null),
            labelWebsite: self::label($data['label_website'] ?? null),
            stampPosition: self::oneOf($data['stamp_position'] ?? null, self::STAMP_POSITIONS, 'none'),
            stampSize: self::oneOf($data['stamp_size'] ?? null, self::STAMP_SIZES, 'medium'),
            identitySize: self::oneOf($data['identity_size'] ?? null, self::IDENTITY_SIZES, 'small'),
            identitySpacing: self::oneOf($data['identity_spacing'] ?? null, self::IDENTITY_SPACINGS, 'tight'),
            logoVertical: self::oneOf($data['logo_vertical'] ?? null, self::LOGO_VERTICALS, 'top'),
        );
    }

    /**
     * @return array<string, string|bool|null>
     */
    public function toArray(): array
    {
        return [
            'color' => $this->color,
            'logo_position' => $this->logoPosition,
            'logo_size' => $this->logoSize,
            'line_numbers' => $this->lineNumbers,
            'signature_box' => $this->signatureBox,
            'footer' => $this->footer,
            'body_font' => $this->bodyFont?->value,
            'heading_font' => $this->headingFont?->value,
            'details_align' => $this->detailsAlign,
            'title_align' => $this->titleAlign,
            'client_position' => $this->clientPosition,
            'dates_align' => $this->datesAlign,
            'title_number' => $this->titleNumber,
            'client_label' => $this->clientLabel,
            'dates_table' => $this->datesTable,
            'words_position' => $this->wordsPosition,
            'terms_order' => $this->termsOrder,
            'text_size' => $this->textSize,
            'margins' => $this->margins,
            'spacing' => $this->spacing,
            'description_width' => $this->descriptionWidth,
            'show_activity' => $this->showActivity,
            'show_address' => $this->showAddress,
            'show_phone' => $this->showPhone,
            'show_email' => $this->showEmail,
            'show_website' => $this->showWebsite,
            'label_ae_card' => $this->labelAeCard,
            'label_nif' => $this->labelNif,
            'label_phone' => $this->labelPhone,
            'label_email' => $this->labelEmail,
            'label_website' => $this->labelWebsite,
            'stamp_position' => $this->stampPosition,
            'stamp_size' => $this->stampSize,
            'identity_size' => $this->identitySize,
            'identity_spacing' => $this->identitySpacing,
            'logo_vertical' => $this->logoVertical,
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function oneOf(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * A custom label: one line of plain text, or null (the standard label is used). It is only ever
     * printed as escaped text.
     */
    private static function label(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $label = trim($value);

        return $label !== '' && mb_strlen($label) <= self::LABEL_MAX_LENGTH && preg_match(PlainText::LINE, $label) === 1 ? $label : null;
    }

    private static function font(mixed $value): ?PdfFont
    {
        return is_string($value) ? PdfFont::tryFrom($value) : null;
    }
}
