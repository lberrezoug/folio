<?php

namespace App\Support\Layouts\Free;

/**
 * Hand-written starting points of the free editor. The four base styles are not converted:
 * each starter is a design of its own, valid by construction (checked by the tests).
 */
final class FreeStarters
{
    /**
     * @return array<string, FreeDesign> by key, "blank" first
     */
    public static function all(): array
    {
        return ['blank' => self::blank(), 'letter' => self::letter(), 'banner' => self::banner()];
    }

    public static function get(string $key): ?FreeDesign
    {
        return self::all()[$key] ?? null;
    }

    public static function label(string $key): string
    {
        return __('layouts.free.starters.'.$key);
    }

    /** The required elements only, so the editor never starts from an unusable page. */
    public static function blank(): FreeDesign
    {
        return self::design([
            self::field('number', 'document_number', 10, 10, 90, 8, ['size' => 16, 'bold' => true]),
            self::table(10, 60, 190, 100),
            self::totals(110, 170, 90, 12),
            self::field('mentions', 'legal_mentions', 10, 190, 190, 25, ['size' => 8]),
        ]);
    }

    /** Logo and issuer on the left, title and client on the right, a rule above the lines. */
    public static function letter(): FreeDesign
    {
        return self::design([
            self::simple('logo', 'logo', 10, 10, 40, 20),
            self::field('issuer', 'issuer_name', 10, 32, 90, 6, ['size' => 11, 'bold' => true]),
            self::field('contact', 'issuer_contact', 10, 39, 90, 14, ['size' => 8]),
            self::field('title', 'document_type', 120, 10, 80, 10, ['size' => 18, 'bold' => true, 'align' => 'right', 'color' => 'accent']),
            self::field('number', 'document_number', 120, 21, 80, 6, ['align' => 'right']),
            self::field('date', 'document_date', 120, 28, 80, 6, ['align' => 'right']),
            self::field('client', 'client_name', 110, 45, 90, 6, ['size' => 11, 'bold' => true]),
            self::field('address', 'client_address', 110, 52, 90, 10, ['size' => 9]),
            self::field('subject', 'document_subject', 10, 66, 190, 7),
            self::table(10, 76, 190, 100),
            self::totals(110, 186, 90, 12),
            self::field('mentions', 'legal_mentions', 10, 204, 190, 25, ['size' => 8]),
            self::field('bank', 'payment_bank', 10, 232, 120, 18, ['size' => 9]),
            [
                'id' => 'rule', 'type' => 'line', 'x' => 10, 'y' => 63, 'w' => 190, 'h' => 0,
                'style' => ['border_color' => 'accent', 'border_width' => 0.4],
            ],
        ]);
    }

    /** A colored band at the top with the title in white. */
    public static function banner(): FreeDesign
    {
        return self::design([
            [
                'id' => 'band', 'type' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 210, 'h' => 32,
                'style' => ['fill' => 'accent'],
            ],
            self::field('title', 'document_type', 10, 10, 100, 10, ['size' => 20, 'bold' => true, 'color' => '#ffffff']),
            self::field('number', 'document_number', 10, 21, 100, 6, ['color' => '#ffffff']),
            self::field('date', 'document_date', 120, 21, 80, 6, ['align' => 'right', 'color' => '#ffffff']),
            self::field('issuer', 'issuer_name', 10, 40, 90, 6, ['size' => 11, 'bold' => true]),
            self::field('contact', 'issuer_contact', 10, 47, 90, 14, ['size' => 8]),
            self::field('client', 'client_name', 110, 40, 90, 6, ['size' => 11, 'bold' => true]),
            self::field('address', 'client_address', 110, 47, 90, 14, ['size' => 9]),
            self::table(10, 72, 190, 100),
            self::totals(110, 182, 90, 12),
            self::field('mentions', 'legal_mentions', 10, 200, 190, 25, ['size' => 8]),
            self::field('payment', 'payment_terms', 10, 230, 190, 20, ['size' => 9]),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $elements
     */
    private static function design(array $elements): FreeDesign
    {
        return FreeDesign::from([
            'version' => FreeDesign::VERSION,
            'margins' => ['top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10],
            'elements' => $elements,
        ]);
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private static function field(string $id, string $field, float $x, float $y, float $w, float $h, array $style = []): array
    {
        return self::simple($id, 'field', $x, $y, $w, $h, $style) + ['field' => $field];
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private static function simple(string $id, string $type, float $x, float $y, float $w, float $h, array $style = []): array
    {
        return ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => $style];
    }

    /**
     * @return array<string, mixed>
     */
    private static function table(float $x, float $y, float $w, float $h): array
    {
        return self::simple('lines', 'table', $x, $y, $w, $h, ['size' => 9]) + ['line_numbers' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private static function totals(float $x, float $y, float $w, float $h): array
    {
        return self::simple('total', 'totals', $x, $y, $w, $h, ['size' => 12, 'bold' => true, 'align' => 'right']);
    }
}
