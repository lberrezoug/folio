<?php

namespace App\Pdf\Concerns;

use App\Enums\LayoutStyle;
use App\Models\Company;
use App\Models\Contact;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Pdf\FreeLayoutRenderer;
use App\Settings\IdentitySettings;
use App\Support\Branding\StampImage;
use App\Support\Layouts\LayoutOptions;
use Illuminate\Support\Facades\Storage;

/**
 * Letterhead (identity, legal notices, logo, color) and client block common to
 * all PDFs, taken from the commercial kit. Values prepared as strings: the
 * views (partials pdf/partials/*) display them escaped.
 *
 * @property-read IdentitySettings $identity
 */
trait BuildsLetterhead
{
    private const DEFAULT_COLOR = '#1f2937';

    private const LOGO_TYPES = ['image/png', 'image/jpeg'];

    /**
     * @return array<string, mixed>
     */
    private function letterhead(?DocumentLayout $layout = null): array
    {
        $identity = $this->identity;
        $options = $layout?->layoutOptions() ?? new LayoutOptions;
        $color = $options->color ?? $identity->primary_color;
        $style = $layout === null || $layout->base_style === LayoutStyle::Free ? LayoutStyle::Detailed : $layout->base_style;

        return [
            'textSize' => $options->textSize,
            'margins' => $options->margins,
            'spacing' => $options->spacing,
            'blockGap' => ['compact' => '3mm', 'normal' => '6mm', 'airy' => '9mm'][$options->spacing],
            'signatureGap' => ['compact' => '4mm', 'normal' => '8mm', 'airy' => '11mm'][$options->spacing],
            'descriptionWidth' => $options->descriptionWidth,
            'color' => preg_match('/^#[0-9a-fA-F]{6}\z/', $color) === 1 ? $color : self::DEFAULT_COLOR,
            'layoutStyle' => $style->value,
            'logoPosition' => $options->logoPosition,
            'identitySize' => $options->identitySize,
            'identitySpacing' => $options->identitySpacing,
            'logoVertical' => $options->logoVertical,
            'detailsAlign' => $options->detailsAlign,
            'titleAlign' => $options->titleAlign,
            'clientPosition' => $options->clientPosition,
            'datesAlign' => $options->datesAlign,
            'showTitleNumber' => $options->titleNumber,
            'clientLabel' => $options->clientLabel,
            'datesTable' => $options->datesTable === 'yes'
                || ($options->datesTable === 'auto' && $style === LayoutStyle::Detailed),
            'wordsBeside' => $options->wordsPosition === 'beside'
                || ($options->wordsPosition === 'auto' && $style === LayoutStyle::Detailed),
            'paymentFirst' => $options->termsOrder === 'payment_first',
            'logoSize' => $options->logoSize,
            'showLineNumbers' => $options->lineNumbers,
            'showSignatureBox' => $options->signatureBox,
            'footer' => $options->footer,
            'logo' => $this->logoDataUri(),
            'stamp' => $this->stampDataUri(),
            'stampPosition' => $options->stampPosition,
            'stampAlign' => ['none' => 'left', 'left' => 'left', 'center' => 'center', 'right' => 'right'][$options->stampPosition],
            'stampBox' => ['small' => [30, 16], 'medium' => [45, 24], 'large' => [65, 35]][$options->stampSize],
            'identityName' => $identity->headerName(),
            'activity' => $options->showActivity ? $identity->displayActivity() : null,
            'contactLines' => self::information([
                $options->showAddress ? $identity->address : null,
                $options->showPhone ? self::labelled($options->labelPhone, $identity->phone) : null,
                $options->showEmail ? self::labelled($options->labelEmail, $identity->email) : null,
                $options->showWebsite ? self::labelled($options->labelWebsite, $identity->website) : null,
            ], $layout),
            // The card number and the tax number are legal mentions: always printed, label reworded at most.
            'legalLines' => self::information([
                filled($identity->ae_card_number)
                    ? ($options->labelAeCard !== null
                        ? "{$options->labelAeCard} {$identity->ae_card_number}"
                        : __('client_documents.common.ae_card', ['number' => (string) $identity->ae_card_number]))
                    : null,
                filled($identity->nif) ? ($options->labelNif ?? 'NIF')." {$identity->nif}" : null,
            ], $layout),
        ];
    }

    /**
     * One date or reference printed next to the title: a sentence, or a label and its
     * value in the table layout.
     *
     * @return array{key: string, line: string, label: string, value: string}
     */
    private static function meta(string $key, string $label, string $parameter, string $value): array
    {
        return [
            'key' => $label,
            'line' => (string) __($key, [$parameter => $value]),
            'label' => (string) __('client_documents.meta.'.$label),
            'value' => $value,
        ];
    }

    /**
     * "Karim BENALI": legal identity of the document and account holder.
     */
    private function holderName(): string
    {
        return trim(($this->identity->first_name ?? '').' '.mb_strtoupper($this->identity->last_name ?? ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function client(Company $company, ?Contact $contact, ?DocumentLayout $layout = null): array
    {
        return $this->clientBlock(Invoice::clientSnapshotFor($company, $contact), $layout);
    }

    /**
     * Client block from flat details (snapshot of an issued invoice).
     *
     * @param  array<string, string|null>  $client
     * @return array<string, mixed>
     */
    private function clientBlock(array $client, ?DocumentLayout $layout = null): array
    {
        $name = $client['contact_name'] ?? null;
        $jobTitle = $client['contact_job_title'] ?? null;

        return [
            'clientName' => $client['legal_name'] ?? '',
            'clientAddress' => $client['address'] ?? null,
            'clientIdLines' => self::information([
                filled($client['nif'] ?? null) ? "NIF {$client['nif']}" : null,
                filled($client['rc'] ?? null) ? "RC {$client['rc']}" : (filled($client['nis'] ?? null) ? "NIS {$client['nis']}" : null),
            ], $layout),
            'attention' => filled($name) ? $name.(filled($jobTitle) ? ", {$jobTitle}" : '') : null,
        ];
    }

    /**
     * Settings logo as a data URI (the only protocol allowed by dompdf),
     * only if it is really a PNG or a JPG.
     */
    private function logoDataUri(): ?string
    {
        $path = $this->identity->logo_path;
        $disk = Storage::disk('local');

        if (blank($path) || ! $disk->exists($path)) {
            return null;
        }

        $mime = $disk->mimeType($path);

        if (! in_array($mime, self::LOGO_TYPES, true)) {
            return null;
        }

        return "data:{$mime};base64,".base64_encode((string) $disk->get($path));
    }

    /**
     * The stamp and signature image of the identity as a data URI, or null when there is none or
     * the file on the disk is no longer a PNG.
     */
    private function stampDataUri(): ?string
    {
        $path = $this->identity->stamp_path;
        $disk = Storage::disk('local');

        if (blank($path) || ! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);

        return StampImage::looksLikePng($bytes) ? 'data:image/png;base64,'.base64_encode($bytes) : null;
    }

    /**
     * A value preceded by its custom label, when there is one.
     */
    private static function labelled(?string $label, ?string $value): ?string
    {
        return $label !== null && filled($value) ? "{$label} {$value}" : $value;
    }

    /**
     * Lines of a block of information: one per item in the detailed style, a single
     * line with separators in the others. Empty items are left out.
     *
     * @param  list<string|null>  $parts
     * @return list<string>
     */
    private static function information(array $parts, ?DocumentLayout $layout): array
    {
        $parts = array_values(array_filter($parts, fn (?string $part): bool => filled($part)));

        if ($parts === [] || in_array($layout?->base_style, [LayoutStyle::Detailed, LayoutStyle::Free], true)) {
            return $parts;
        }

        return [implode(' · ', $parts)];
    }

    /**
     * The layout to draw with: the Default style when there is none, and for a free layout whose
     * stored design is no longer valid (same options) instead of failing.
     */
    private function usableLayout(?DocumentLayout $layout): ?DocumentLayout
    {
        // No layout chosen and no default saved: the Default style with its default options.
        if ($layout === null) {
            return new DocumentLayout(['base_style' => LayoutStyle::Detailed]);
        }

        if ($layout->base_style !== LayoutStyle::Free || $layout->freeDesign() !== null) {
            return $layout;
        }

        $default = $layout->replicate();
        $default->base_style = LayoutStyle::Detailed;

        return $default;
    }

    /**
     * HTML of a free layout (elements placed on the page) for the data of a document, or null
     * when the layout is not a free one.
     *
     * @param  array<string, mixed>  $data
     */
    private function freeHtml(?DocumentLayout $layout, array $data): ?string
    {
        $design = $layout?->base_style === LayoutStyle::Free ? $layout->freeDesign() : null;

        if ($design === null) {
            return null;
        }

        $options = $layout->layoutOptions();

        return app(FreeLayoutRenderer::class)->html($design, $data, $options->bodyFont, $options->headingFont);
    }

    /**
     * Non-empty lines of a multi-line text input (payment terms).
     *
     * @return list<string>
     */
    private static function lines(?string $text): array
    {
        return array_values(array_filter(
            preg_split('/\R/', trim($text ?? '')) ?: [],
            fn (string $line): bool => trim($line) !== '',
        ));
    }
}
