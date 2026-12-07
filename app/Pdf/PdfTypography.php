<?php

namespace App\Pdf;

use App\Enums\DocumentTheme;
use App\Enums\PdfFont;
use App\Settings\DocumentSettings;
use Throwable;

/**
 * Fonts of PDF documents chosen by the owner (Settings > Documents), for both engines:
 * mPDF (multi-page documents) and dompdf (quotes, invoices, credit notes, letters...).
 * No choice = the theme fonts for mPDF and DejaVu Sans for dompdf, as before.
 */
final class PdfTypography
{
    private const NARROW_NO_BREAK_SPACE = "\u{202F}";

    private const NO_BREAK_SPACE = "\u{00A0}";

    /**
     * Files of resources/fonts without the narrow no-break space (U+202F), the thousands
     * separator of amounts. Kept in sync with the files by PdfTypographyTest.
     */
    public const FILES_WITHOUT_NARROW_NO_BREAK_SPACE = [
        'Geist-Italic.ttf', 'Geist-Regular.ttf', 'Geist-SemiBold.ttf',
        'IBMPlexMono-Medium.ttf', 'IBMPlexMono-Regular.ttf',
        'Manrope-Regular.ttf', 'Manrope-SemiBold.ttf',
        'Spectral-Italic.ttf', 'Spectral-Medium.ttf', 'Spectral-SemiBold.ttf',
    ];

    public function __construct(private readonly DocumentSettings $settings) {}

    public function bodyFont(): ?PdfFont
    {
        return $this->font(fn (): ?string => $this->settings->pdf_body_font);
    }

    public function headingFont(): ?PdfFont
    {
        return $this->font(fn (): ?string => $this->settings->pdf_heading_font);
    }

    /**
     * mPDF font map of a theme, with the chosen text (body) and heading (display) fonts.
     *
     * @return array<string, array<string, string>>
     */
    public function mpdfFonts(DocumentTheme $theme): array
    {
        $fonts = $theme->fonts();

        if ($body = $this->bodyFont()) {
            $fonts['body'] = $body->files();
        }

        if ($heading = $this->headingFont()) {
            $fonts['display'] = $heading->files();
        }

        return $fonts;
    }

    /**
     * HTML for dompdf with the chosen fonts: @font-face rules embedding the bundled files and
     * the text and heading families, added at the end of the head so they win. Fonts given
     * by a document layout replace those of the settings.
     */
    public function forDompdf(string $html, ?PdfFont $body = null, ?PdfFont $heading = null): string
    {
        $body ??= $this->bodyFont();
        $heading ??= $this->headingFont() ?? $body;
        $css = '';

        foreach (array_unique(array_filter([$body, $heading]), SORT_REGULAR) as $font) {
            $css .= $this->fontFaces($font);
        }

        if ($body !== null) {
            $css .= "body { font-family: '{$body->dompdfFamily()}', 'DejaVu Sans', sans-serif; }";
        }

        if ($heading !== null) {
            $css .= ".identity-name, .heading, h1, h2, h3 { font-family: '{$heading->dompdfFamily()}', 'DejaVu Sans', sans-serif; }";
        }

        if ($css !== '') {
            $html = str_contains($html, '</head>')
                ? str_replace('</head>', '<style>'.$css.'</style></head>', $html)
                : '<style>'.$css.'</style>'.$html;
        }

        return $this->withSupportedSpaces($html, array_merge(...array_map(
            fn (PdfFont $font): array => array_values($font->files()),
            array_filter([$body, $heading]),
        )));
    }

    /**
     * Replaces the narrow no-break space with a no-break space when one of the fonts lacks it,
     * so amounts never show an empty box. Nothing else changes.
     *
     * @param  list<string>  $files
     */
    public function withSupportedSpaces(string $html, array $files): string
    {
        return array_intersect($files, self::FILES_WITHOUT_NARROW_NO_BREAK_SPACE) === []
            ? $html
            : str_replace(self::NARROW_NO_BREAK_SPACE, self::NO_BREAK_SPACE, $html);
    }

    /**
     * Files used by an mPDF font map.
     *
     * @param  array<string, array<string, string>>  $fonts
     * @return list<string>
     */
    public static function filesOf(array $fonts): array
    {
        return array_merge(...array_map('array_values', array_values($fonts)));
    }

    /**
     * @font-face rules of these fonts (embedded files), for documents that set fonts element by element.
     *
     * @param  list<PdfFont>  $fonts
     */
    public function facesOf(array $fonts): string
    {
        return implode('', array_map(fn (PdfFont $font): string => $this->fontFaces($font), $fonts));
    }

    /** @var array<string, string> @font-face CSS by font, built once per process (base64 of the files). */
    private static array $fontFaces = [];

    private function fontFaces(PdfFont $font): string
    {
        return self::$fontFaces[$font->value] ??= $this->buildFontFaces($font);
    }

    private function buildFontFaces(PdfFont $font): string
    {
        $css = '';
        $styles = ['R' => ['normal', 'normal'], 'B' => ['bold', 'normal'], 'I' => ['normal', 'italic']];

        foreach ($font->files() as $style => $file) {
            [$weight, $fontStyle] = $styles[$style];
            // data:// URI: the only protocol dompdf is allowed to load (config/dompdf.php).
            $data = 'data:font/ttf;base64,'.base64_encode((string) file_get_contents(resource_path('fonts/'.$file)));
            $css .= "@font-face { font-family: '{$font->dompdfFamily()}'; font-weight: {$weight}; font-style: {$fontStyle}; src: url('{$data}') format('truetype'); }";
        }

        return $css;
    }

    /**
     * @param  callable(): ?string  $read
     */
    private function font(callable $read): ?PdfFont
    {
        try {
            $value = $read();
        } catch (Throwable) {
            return null;
        }

        return is_string($value) ? PdfFont::tryFrom($value) : null;
    }
}
