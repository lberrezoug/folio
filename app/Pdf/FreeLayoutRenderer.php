<?php

namespace App\Pdf;

use App\Enums\PdfFont;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Layouts\Free\FreeElement;
use App\Support\Layouts\Free\FreeElementType;
use App\Support\Layouts\Free\FreeField;
use App\Support\Layouts\Free\FreeStyle;

/**
 * HTML of a "free" layout: the elements of a validated design placed on the page, filled with
 * the data of a document. Nothing typed by the user reaches the markup unescaped: positions
 * and sizes are bounded numbers, colors are #rrggbb, fonts come from the PdfFont enum.
 *
 * dompdf rules (measured in the technical trial): never reset the margin of html (it cancels
 *
 * @page); absolute and fixed boxes start at the content area, so the page margins are
 * subtracted; the line height is divided by the coefficient of the font (FontMetrics); the
 * lines table and what follows it are in normal flow so they continue on the next pages.
 *
 * Placement of an element, by its box:
 *  - entirely in the top or bottom margin: repeated on every page (position: fixed);
 *  - starting at or below the top of the lines table: a block that follows the last line, in
 *    flow, grouped in a band with the blocks that share its vertical range;
 *  - anywhere else: absolute, first page only.
 */
final class FreeLayoutRenderer
{
    private const DEFAULT_TEXT_COLOR = '#1f2937';

    private const MUTED_COLOR = '#4b5563';

    /** Font of an element without one when the owner chose no body font: a bundled, measured font. */
    private const DEFAULT_FONT = PdfFont::Geist;

    private const FALLBACK_ACCENT = '#1f2937';

    private const EPSILON = 0.01;

    public function __construct(private readonly PdfTypography $typography) {}

    /**
     * @param  array<string, mixed>  $data  data of the PDF class of the document
     */
    public function html(FreeDesign $design, array $data, ?PdfFont $bodyFont = null, ?PdfFont $headingFont = null): string
    {
        // Fonts the document declares by itself (body and heading), as PdfTypography::forDompdf does.
        $bodyFont ??= $this->typography->bodyFont();
        $headingFont ??= $this->typography->headingFont() ?? $bodyFont;
        $accent = is_string($data['color'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}\z/', $data['color']) === 1 ? $data['color'] : self::FALLBACK_ACCENT;
        $context = new FreeRenderContext($design, $data, $bodyFont ?? self::DEFAULT_FONT, $accent);

        $html = view('pdf.free-layout', $this->viewData($context) + [
            'margins' => $this->margins($design),
            'extraFonts' => $this->typography->facesOf($this->extraFonts($design, $context->bodyFont, $bodyFont, $headingFont)),
            'isDraft' => (bool) ($data['isDraft'] ?? false),
            'title' => (string) ($data['heading'] ?? ''),
        ])->render();

        return $this->typography->withSupportedSpaces($html, $this->fontFiles($design, $context->bodyFont, $bodyFont, $headingFont));
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(FreeRenderContext $context): array
    {
        $design = $context->design;
        $top = $design->margins['top'];
        $bottom = $design->margins['bottom'];
        $table = null;

        foreach ($design->elements as $element) {
            if ($element->type === FreeElementType::Table) {
                $table = $element;
            }
        }

        $repeated = [];
        $first = [];
        $following = [];

        foreach ($design->elements as $element) {
            if ($element === $table) {
                continue;
            }

            if ($element->y + $element->h <= $top + self::EPSILON) {
                $repeated[] = $this->block($context, $element, 'fixed', $element->x - $design->margins['left'], $element->y - $top);
            } elseif ($element->y >= FreeDesign::PAGE_HEIGHT - $bottom - self::EPSILON) {
                $repeated[] = $this->block($context, $element, 'fixed', $element->x - $design->margins['left'], $element->y - $top);
            } elseif ($table !== null && $element->y >= $table->y - self::EPSILON) {
                $following[] = $element;
            } else {
                $first[] = $this->block($context, $element, 'absolute', $element->x - $design->margins['left'], $element->y - $top);
            }
        }

        return [
            'repeated' => $repeated,
            'first' => $first,
            'table' => $table === null ? null : $this->table($context, $table),
            'bands' => $table === null ? [] : $this->bands($context, $following, $table->y + $table->h),
        ];
    }

    /**
     * Blocks that follow the table, grouped by shared vertical range, each band separated from
     * the previous one by the gap of the design.
     *
     * @param  list<FreeElement>  $elements
     * @return list<array{style: string, blocks: list<array<string, mixed>>}>
     */
    private function bands(FreeRenderContext $context, array $elements, float $previousBottom): array
    {
        usort($elements, fn (FreeElement $a, FreeElement $b): int => [$a->y, $a->x] <=> [$b->y, $b->x]);
        $groups = [];

        foreach ($elements as $element) {
            $last = array_key_last($groups);

            if ($last !== null && $element->y < $groups[$last]['bottom'] - self::EPSILON) {
                $groups[$last]['elements'][] = $element;
                $groups[$last]['bottom'] = max($groups[$last]['bottom'], $element->y + $element->h);

                continue;
            }

            $groups[] = ['top' => $element->y, 'bottom' => $element->y + $element->h, 'elements' => [$element]];
        }

        $left = $context->design->margins['left'];
        $bands = [];

        foreach ($groups as $group) {
            $blocks = array_map(
                fn (FreeElement $element): array => $this->block($context, $element, 'absolute', $element->x - $left, $element->y - $group['top']),
                $group['elements'],
            );

            // A band that prints nothing (fields the document does not have) must not take room:
            // it could push an empty page after a table that ends at the bottom of a page. The
            // gap is kept for the next band, which measures from the last band that printed.
            if (array_filter($blocks, fn (array $block): bool => $block['prints']) === []) {
                continue;
            }

            $bands[] = [
                'style' => 'margin-top: '.self::mm(max(0.0, $group['top'] - $previousBottom)).'; height: '.self::mm($group['bottom'] - $group['top']).';',
                'blocks' => $blocks,
            ];
            $previousBottom = $group['bottom'];
        }

        return $bands;
    }

    /**
     * One box: its inline style and what it prints.
     *
     * @return array<string, mixed>
     */
    private function block(FreeRenderContext $context, FreeElement $element, string $position, float $left, float $top): array
    {
        $style = $element->style;
        $isLine = $element->type === FreeElementType::Line;
        $border = $isLine ? 0.0 : $style->borderWidth;
        $declarations = [
            'position' => $position,
            'left' => self::mm($left),
            'top' => self::mm($top),
            'width' => self::mm(max(0.0, $element->w - 2 * $border)),
            'height' => self::mm(max(0.0, $element->h - 2 * $border)),
        ];

        // A required element is never cut off by its box: the document number, the totals and the
        // legal mentions always print in full, even when real data is longer than the box.
        if ($element->type === FreeElementType::Totals || ($element->field !== null && in_array($element->field, FreeField::requiredFields(), true))) {
            $declarations['overflow'] = 'visible';
        }

        if ($isLine) {
            $color = $this->color($context, $style->borderColor ?? $style->color);
            $declarations[$element->w > 0.0 ? 'border-top' : 'border-left'] = self::mm($style->borderWidth).' solid '.$color;
        }

        if ($element->type === FreeElementType::Rectangle || $element->type === FreeElementType::Text || $element->type === FreeElementType::Field || $element->type === FreeElementType::Totals) {
            if ($style->fill !== null) {
                $declarations['background-color'] = $this->color($context, $style->fill);
            }

            if ($border > 0.0) {
                $declarations['border'] = self::mm($border).' solid '.$this->color($context, $style->borderColor ?? $style->color);
            }
        }

        $lines = [];
        $image = null;

        match ($element->type) {
            FreeElementType::Text => $lines = [['text' => (string) $element->text, 'muted' => false]],
            FreeElementType::Field => $lines = $element->field === null ? [] : FreeFieldValues::lines($element->field, $context->data),
            FreeElementType::Totals => $lines = [['text' => FreeFieldValues::totalLine($context->data), 'muted' => false]],
            FreeElementType::Logo => $image = is_string($context->data['logo'] ?? null) ? $context->data['logo'] : null,
            FreeElementType::Stamp => $image = is_string($context->data['stamp'] ?? null) ? $context->data['stamp'] : null,
            default => null,
        };

        if ($lines !== []) {
            $declarations += $this->typography($context, $style);
            $declarations['white-space'] = 'pre-line';
        }

        $decorative = in_array($element->type, [FreeElementType::Rectangle, FreeElementType::Line], true)
            || $style->fill !== null || $border > 0.0;

        return [
            'id' => $element->id,
            'prints' => $decorative || $lines !== [] || $image !== null,
            'style' => $this->inline($declarations),
            'lines' => array_map(fn (array $line): array => [
                'text' => $line['text'],
                'style' => $line['muted'] && $style->color === null ? 'color: '.self::MUTED_COLOR.';' : null,
            ], $lines),
            'image' => $image,
            'imageStyle' => 'max-width: '.self::mm($element->w).'; max-height: '.self::mm($element->h).';',
        ];
    }

    /**
     * The lines table, in flow: it starts where the design puts it, is at least as high as in
     * the design, and continues on the next pages when it has more rows.
     *
     * @return array<string, mixed>
     */
    private function table(FreeRenderContext $context, FreeElement $element): array
    {
        $style = $element->style;
        $design = $context->design;
        $content = FreeFieldValues::table($context->data, $element->lineNumbers);
        $header = $this->color($context, $style->fill ?? 'accent');
        $border = $style->borderWidth > 0.0 ? ' border: '.self::mm($style->borderWidth).' solid '.$this->color($context, $style->borderColor ?? $style->color).';' : '';
        $declarations = [
            'margin-top' => self::mm(max(0.0, $element->y - $design->margins['top'])),
            'margin-left' => self::mm($element->x - $design->margins['left']),
            'width' => self::mm($element->w),
            'min-height' => self::mm($element->h),
        ] + $this->typography($context, $style, includeAlign: false);

        $fixed = array_sum(array_map(fn (array $column): float => (float) $column['width'], $content['columns']));

        return [
            'id' => $element->id,
            'style' => $this->inline($declarations),
            'headerStyle' => 'background-color: '.$header.'; color: '.($this->isDark($header) ? '#ffffff' : self::DEFAULT_TEXT_COLOR).';',
            'borderStyle' => trim($border),
            'columns' => array_map(fn (array $column): array => [
                'key' => $column['key'],
                'label' => $column['label'],
                'style' => 'text-align: '.$column['align'].'; width: '.($column['width'] === null ? max(10.0, 100.0 - $fixed) : $column['width']).'%;',
            ], $content['columns']),
            'rows' => $content['rows'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function typography(FreeRenderContext $context, FreeStyle $style, bool $includeAlign = true): array
    {
        $font = $style->font ?? $context->bodyFont;
        $declarations = ['font-family' => $font->dompdfFamily()];
        $declarations['font-size'] = self::number($style->size).'pt';
        $declarations['font-weight'] = $style->bold ? 'bold' : 'normal';
        $declarations['font-style'] = $style->italic ? 'italic' : 'normal';
        $declarations['line-height'] = self::number($style->size * $style->lineHeight / FontMetrics::lineCoefficient($font)).'pt';
        $declarations['color'] = $this->color($context, $style->color);

        if ($includeAlign) {
            $declarations['text-align'] = $style->align;
        }

        return $declarations;
    }

    private function color(FreeRenderContext $context, ?string $color): string
    {
        return match (true) {
            $color === null => self::DEFAULT_TEXT_COLOR,
            $color === 'accent' => $context->accent,
            default => strtolower($color),
        };
    }

    private function isDark(string $hex): bool
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 160;
    }

    /**
     * @param  array<string, string>  $declarations
     */
    private function inline(array $declarations): string
    {
        $css = '';

        foreach ($declarations as $name => $value) {
            $css .= "{$name}: {$value}; ";
        }

        return rtrim($css);
    }

    /**
     * @return array{top: string, right: string, bottom: string, left: string}
     */
    private function margins(FreeDesign $design): array
    {
        return array_map(self::mm(...), $design->margins);
    }

    /**
     * Fonts the elements use that the document does not already declare as body or heading font.
     *
     * @return list<PdfFont>
     */
    private function extraFonts(FreeDesign $design, PdfFont $default, ?PdfFont $body, ?PdfFont $heading): array
    {
        return array_values(array_filter(
            $this->usedFonts($design, $default),
            fn (PdfFont $font): bool => $font !== $body && $font !== $heading,
        ));
    }

    /**
     * @return list<string>
     */
    private function fontFiles(FreeDesign $design, PdfFont $default, ?PdfFont $body, ?PdfFont $heading): array
    {
        $fonts = [...$this->usedFonts($design, $default), ...array_filter([$body, $heading])];

        return array_values(array_unique(array_merge([], ...array_map(fn (PdfFont $font): array => array_values($font->files()), $fonts))));
    }

    /**
     * @return list<PdfFont>
     */
    private function usedFonts(FreeDesign $design, PdfFont $default): array
    {
        $fonts = [$default->value => $default];

        foreach ($design->elements as $element) {
            if ($element->style->font !== null) {
                $fonts[$element->style->font->value] = $element->style->font;
            }
        }

        return array_values($fonts);
    }

    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }

    private static function mm(float $value): string
    {
        return self::number($value).'mm';
    }
}
