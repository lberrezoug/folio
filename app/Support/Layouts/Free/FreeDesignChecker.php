<?php

namespace App\Support\Layouts\Free;

use App\Enums\PdfFont;
use App\Pdf\FontMetrics;

/**
 * Guard rails of the free editor: finds what would go wrong on the printed page without
 * changing the design. Geometry (overlap, margins, table) comes from the design alone; the
 * text that does not fit is measured against samples of the data a document prints.
 *
 * What a required element (document number, legal mentions, totals, lines table) must keep is
 * an error: it stays readable, visible and whole. Everything else is a warning.
 */
final class FreeDesignChecker
{
    /** Width tolerance between the measure here and dompdf (about 1 % measured), plus a margin. */
    private const WIDTH_SAFETY = 0.98;

    /** Overlaps and margins smaller than this are not worth a warning (mm). */
    private const TOLERANCE = 0.5;

    /** Below this contrast ratio a text is not readable on its background. */
    private const ILLEGIBLE_RATIO = 1.5;

    private const LOW_CONTRAST_RATIO = 3.0;

    private const DEFAULT_COLOR = '#1f2937';

    private const MM_PER_POINT = 25.4 / 72;

    /** Body font of an element with none: as in the renderer. */
    private const DEFAULT_FONT = PdfFont::Geist;

    /**
     * @param  list<array<string, list<string>>>  $samples  lines printed by each field (key = field value) and by the totals (key "totals"), one entry per sample document
     * @param  string  $accent  #rrggbb of the accent color of the identity
     * @return list<FreeIssue>
     */
    public function check(FreeDesign $design, array $samples = [], string $accent = '#1f2937', ?PdfFont $bodyFont = null): array
    {
        $issues = [
            ...$this->legibility($design, $accent),
            ...$this->hidden($design),
            ...$this->margins($design),
            ...$this->overlaps($design),
            ...$this->table($design),
            ...$this->fit($design, $samples, $bodyFont ?? self::DEFAULT_FONT),
        ];
        $unique = [];

        foreach ($issues as $issue) {
            $unique[$issue->key()] = $issue;
        }

        $issues = array_values($unique);
        usort($issues, fn (FreeIssue $a, FreeIssue $b): int => [$a->isError() ? 0 : 1] <=> [$b->isError() ? 0 : 1]);

        return $issues;
    }

    /**
     * @param  list<FreeIssue>  $issues
     * @return list<FreeIssue>
     */
    public static function errors(array $issues): array
    {
        return array_values(array_filter($issues, fn (FreeIssue $issue): bool => $issue->isError()));
    }

    /**
     * Text and fill colors that make an element unreadable.
     *
     * @return list<FreeIssue>
     */
    private function legibility(FreeDesign $design, string $accent): array
    {
        $issues = [];

        foreach ($design->elements as $index => $element) {
            if (! self::printsText($element)) {
                continue;
            }

            $text = self::resolve($element->style->color ?? self::DEFAULT_COLOR, $accent);
            $background = $this->backgroundOf($design, $index, $accent);
            $ratio = self::contrast($text, $background);

            if ($ratio < self::ILLEGIBLE_RATIO && self::isRequired($element)) {
                $issues[] = new FreeIssue(FreeIssue::ERROR, 'illegible', [$element->id], ['name' => $this->name($element)]);
            } elseif ($ratio < self::LOW_CONTRAST_RATIO) {
                $issues[] = new FreeIssue(FreeIssue::WARNING, 'low_contrast', [$element->id], ['name' => $this->name($element)]);
            }
        }

        return $issues;
    }

    /**
     * A required element drawn under a later element that has a fill and covers it.
     *
     * @return list<FreeIssue>
     */
    private function hidden(FreeDesign $design): array
    {
        $issues = [];

        foreach ($design->elements as $index => $element) {
            if (! self::isRequired($element)) {
                continue;
            }

            foreach (array_slice($design->elements, $index + 1) as $above) {
                if ($above->style->fill !== null && self::fillable($above) && self::covers($above, $element)) {
                    $issues[] = new FreeIssue(FreeIssue::ERROR, 'hidden', [$element->id, $above->id], ['name' => $this->name($element), 'other' => $this->name($above)]);

                    break;
                }
            }
        }

        return $issues;
    }

    /**
     * Content that straddles a margin of the page (printers cut it, and the placement rules
     * of the PDF treat the margins as header and footer areas).
     *
     * @return list<FreeIssue>
     */
    private function margins(FreeDesign $design): array
    {
        $m = $design->margins;
        $issues = [];

        foreach ($design->elements as $element) {
            if (! self::printsContent($element)) {
                continue;
            }

            $right = $element->x + $element->w;
            $bottom = $element->y + $element->h;
            $crossesSide = $element->x < $m['left'] - self::TOLERANCE || $right > FreeDesign::PAGE_WIDTH - $m['right'] + self::TOLERANCE;
            $crossesTop = $element->y < $m['top'] - self::TOLERANCE && $bottom > $m['top'] + self::TOLERANCE;
            $crossesBottom = $element->y < FreeDesign::PAGE_HEIGHT - $m['bottom'] - self::TOLERANCE && $bottom > FreeDesign::PAGE_HEIGHT - $m['bottom'] + self::TOLERANCE;

            if ($crossesSide || $crossesTop || $crossesBottom) {
                $issues[] = new FreeIssue(FreeIssue::WARNING, 'margin', [$element->id], ['name' => $this->name($element)]);
            }
        }

        return $issues;
    }

    /**
     * Two elements that print content over the same area. Rectangles and lines are decoration
     * and may sit under anything.
     *
     * @return list<FreeIssue>
     */
    private function overlaps(FreeDesign $design): array
    {
        $issues = [];
        $content = array_values(array_filter($design->elements, self::printsContent(...)));

        foreach ($content as $i => $a) {
            foreach (array_slice($content, $i + 1) as $b) {
                // What starts inside the lines table follows it instead (see table()).
                if (self::startsInside($a, $b) || self::startsInside($b, $a)) {
                    continue;
                }

                if (self::intersects($a, $b)) {
                    $issues[] = new FreeIssue(FreeIssue::WARNING, 'overlap', [$a->id, $b->id], ['name' => $this->name($a), 'other' => $this->name($b)]);
                }
            }
        }

        return $issues;
    }

    /**
     * What follows the lines table moves down with it: blocks that start inside its box, and a
     * block group too tall for one page.
     *
     * @return list<FreeIssue>
     */
    private function table(FreeDesign $design): array
    {
        $table = null;

        foreach ($design->elements as $element) {
            if ($element->type === FreeElementType::Table) {
                $table = $element;
            }
        }

        if ($table === null) {
            return [];
        }

        $m = $design->margins;
        $limit = FreeDesign::PAGE_HEIGHT - $m['bottom'];
        $issues = [];
        $following = [];

        foreach ($design->elements as $element) {
            $inMargin = $element->y + $element->h <= $m['top'] + self::TOLERANCE || $element->y >= $limit - self::TOLERANCE;

            if ($element === $table || $inMargin || $element->y < $table->y - self::TOLERANCE) {
                continue;
            }

            $following[] = $element;

            if ($element->y < $table->y + $table->h - self::TOLERANCE && $element->y > $table->y + self::TOLERANCE) {
                $issues[] = new FreeIssue(FreeIssue::WARNING, 'inside_table', [$element->id, $table->id], ['name' => $this->name($element)]);
            }
        }

        if ($following !== []) {
            $top = min(array_map(fn (FreeElement $e): float => $e->y, $following));
            $bottom = max(array_map(fn (FreeElement $e): float => $e->y + $e->h, $following));

            if ($bottom - $top > $limit - $m['top'] - self::TOLERANCE) {
                $issues[] = new FreeIssue(FreeIssue::WARNING, 'tail_too_tall', array_map(fn (FreeElement $e): string => $e->id, $following));
            }
        }

        return $issues;
    }

    /**
     * Text that is cut off in its box, measured on each sample document.
     *
     * @param  list<array<string, list<string>>>  $samples
     * @return list<FreeIssue>
     */
    private function fit(FreeDesign $design, array $samples, PdfFont $bodyFont): array
    {
        $issues = [];

        foreach ($design->elements as $element) {
            foreach ($this->linesOf($element, $samples) as $lines) {
                if ($lines === [] || $this->fits($element, $lines, $bodyFont)) {
                    continue;
                }

                $issues[] = new FreeIssue(
                    self::isRequired($element) ? FreeIssue::ERROR : FreeIssue::WARNING,
                    'cut',
                    [$element->id],
                    ['name' => $this->name($element)],
                );

                break;
            }
        }

        return $issues;
    }

    /**
     * @param  list<array<string, list<string>>>  $samples
     * @return list<list<string>> one list of lines per sample (the typed text alone for a text element)
     */
    private function linesOf(FreeElement $element, array $samples): array
    {
        return match ($element->type) {
            FreeElementType::Text => [$element->text === null ? [] : [$element->text]],
            FreeElementType::Field => array_map(fn (array $sample): array => $element->field === null ? [] : ($sample[$element->field->value] ?? []), $samples),
            FreeElementType::Totals => array_map(fn (array $sample): array => $sample['totals'] ?? [], $samples),
            default => [],
        };
    }

    /**
     * @param  list<string>  $lines
     */
    private function fits(FreeElement $element, array $lines, PdfFont $bodyFont): bool
    {
        $style = $element->style;
        $border = $style->borderWidth;
        $width = ($element->w - 2 * $border) * self::WIDTH_SAFETY;
        $height = $element->h - 2 * $border;
        $font = $style->font ?? $bodyFont;
        $count = 0;

        foreach ($lines as $line) {
            foreach (preg_split('/\R/', $line) ?: [] as $part) {
                $wrapped = $this->wrap($font, $style, $part, $width);

                if ($wrapped === null) {
                    return false;
                }

                $count += $wrapped;
            }
        }

        return $count * $style->size * $style->lineHeight * self::MM_PER_POINT <= $height + 0.01;
    }

    /**
     * Number of lines a text takes in a width, or null when a word is wider than the box.
     */
    private function wrap(PdfFont $font, FreeStyle $style, string $text, float $width): ?int
    {
        if (trim($text) === '') {
            return 1;
        }

        $lines = 1;
        $current = 0.0;
        $space = FontMetrics::textWidth($font, ' ', $style->size, $style->bold, $style->italic);

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $length = FontMetrics::textWidth($font, $word, $style->size, $style->bold, $style->italic);

            if ($length > $width) {
                return null;
            }

            if ($current === 0.0) {
                $current = $length;
            } elseif ($current + $space + $length <= $width) {
                $current += $space + $length;
            } else {
                $lines++;
                $current = $length;
            }
        }

        return $lines;
    }

    private static function printsText(FreeElement $element): bool
    {
        return in_array($element->type, [FreeElementType::Text, FreeElementType::Field, FreeElementType::Totals, FreeElementType::Table], true);
    }

    private static function printsContent(FreeElement $element): bool
    {
        return $element->type !== FreeElementType::Line && $element->type !== FreeElementType::Rectangle;
    }

    private static function fillable(FreeElement $element): bool
    {
        return $element->type !== FreeElementType::Line && $element->type !== FreeElementType::Logo && $element->type !== FreeElementType::Stamp && $element->type !== FreeElementType::Table;
    }

    private static function isRequired(FreeElement $element): bool
    {
        return $element->type === FreeElementType::Table
            || $element->type === FreeElementType::Totals
            || ($element->field !== null && in_array($element->field, FreeField::requiredFields(), true));
    }

    private static function startsInside(FreeElement $element, FreeElement $table): bool
    {
        return $table->type === FreeElementType::Table && $element->y > $table->y + self::TOLERANCE && $element->y < $table->y + $table->h;
    }

    private static function intersects(FreeElement $a, FreeElement $b): bool
    {
        return min($a->x + $a->w, $b->x + $b->w) - max($a->x, $b->x) > self::TOLERANCE
            && min($a->y + $a->h, $b->y + $b->h) - max($a->y, $b->y) > self::TOLERANCE;
    }

    /** The upper element covers at least 95 % of the lower one. */
    private static function covers(FreeElement $above, FreeElement $below): bool
    {
        $width = min($above->x + $above->w, $below->x + $below->w) - max($above->x, $below->x);
        $height = min($above->y + $above->h, $below->y + $below->h) - max($above->y, $below->y);

        return $width > 0 && $height > 0 && $width * $height >= 0.95 * $below->w * $below->h;
    }

    /**
     * Color behind the text of the element at this index: its own fill, else the fill of the
     * last earlier element that contains its center, else the white page.
     */
    private function backgroundOf(FreeDesign $design, int $index, string $accent): string
    {
        $element = $design->elements[$index];

        if ($element->type === FreeElementType::Table) {
            return '#ffffff';
        }

        if ($element->style->fill !== null) {
            return self::resolve($element->style->fill, $accent);
        }

        $cx = $element->x + $element->w / 2;
        $cy = $element->y + $element->h / 2;

        for ($i = $index - 1; $i >= 0; $i--) {
            $under = $design->elements[$i];

            if ($under->style->fill !== null && self::fillable($under) && $cx >= $under->x && $cx <= $under->x + $under->w && $cy >= $under->y && $cy <= $under->y + $under->h) {
                return self::resolve($under->style->fill, $accent);
            }
        }

        return '#ffffff';
    }

    private static function resolve(string $color, string $accent): string
    {
        return strtolower($color === 'accent' ? $accent : $color);
    }

    /**
     * WCAG contrast ratio of two #rrggbb colors, from 1 to 21.
     */
    private static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $part): float {
            $channel = hexdec($part) / 255;

            return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private function name(FreeElement $element): string
    {
        return match ($element->type) {
            FreeElementType::Field => $element->field === null ? __('layouts.free.editor.types.field') : $element->field->getLabel(),
            FreeElementType::Text => __('layouts.free.editor.types.text').' "'.mb_substr((string) $element->text, 0, 24).'"',
            default => __('layouts.free.editor.types.'.$element->type->value),
        };
    }
}
