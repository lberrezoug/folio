<?php

namespace App\Pdf;

use App\Enums\PdfFont;
use FontLib\Font;
use RuntimeException;

/**
 * Line pitch coefficient of a font in dompdf. dompdf stretches the line height of a font by a
 * factor of its own, 1.1 x (ascent + descent) / unitsPerEm (hhea table), constant at every size:
 * a line height given in the free layout editor must be divided by it to come out as drawn.
 * Read from the font file, so there is no table to maintain (a test pins the known values).
 */
final class FontMetrics
{
    private const DOMPDF_FACTOR = 1.1;

    /** @var array<string, float> */
    private static array $coefficients = [];

    /** @var array<string, array{upm: float, map: array<int, int>, advances: array<int, float>}> */
    private static array $glyphs = [];

    /**
     * Only the bundled fonts: the coefficient of the default font of dompdf (DejaVu Sans) does not
     * follow this rule, which is why a free layout always draws with one of the bundled fonts.
     */
    public static function lineCoefficient(PdfFont $font): float
    {
        return self::$coefficients[$font->value] ??= self::read(resource_path('fonts/'.$font->files()['R']));
    }

    private static function read(string $path): float
    {
        $file = Font::load($path);

        if ($file === null) {
            throw new RuntimeException("Cannot read the font file {$path}.");
        }

        $file->parse();
        $hhea = $file->getData('hhea');
        $unitsPerEm = $file->getData('head', 'unitsPerEm');
        $file->close();

        if (! is_array($hhea) || ! is_numeric($unitsPerEm) || (float) $unitsPerEm <= 0.0) {
            throw new RuntimeException("The font file {$path} has no usable metrics.");
        }

        return round(self::DOMPDF_FACTOR * (abs((float) $hhea['ascent']) + abs((float) $hhea['descent'])) / (float) $unitsPerEm, 4);
    }

    /**
     * Width in millimetres of a text on one line, from the advance widths of the font file
     * (no kerning: the estimate is used to warn, with a safety margin, never to place anything).
     * Bold and italic pick the matching face of the family; a missing face falls back to the
     * regular one.
     */
    public static function textWidth(PdfFont $font, string $text, float $sizePt, bool $bold = false, bool $italic = false): float
    {
        $files = $font->files();
        $key = $bold && isset($files['B']) ? 'B' : ($italic && isset($files['I']) ? 'I' : 'R');
        $glyphs = self::glyphs(resource_path('fonts/'.$files[$key]));
        $units = 0.0;

        foreach (mb_str_split($text) as $char) {
            $glyph = $glyphs['map'][mb_ord($char)] ?? 0;
            $units += $glyphs['advances'][$glyph] ?? ($glyphs['advances'][0] ?? 0.0);
        }

        return $units / $glyphs['upm'] * $sizePt * 25.4 / 72;
    }

    /**
     * @return array{upm: float, map: array<int, int>, advances: array<int, float>}
     */
    private static function glyphs(string $path): array
    {
        if (isset(self::$glyphs[$path])) {
            return self::$glyphs[$path];
        }

        $file = Font::load($path);

        if ($file === null) {
            throw new RuntimeException("Cannot read the font file {$path}.");
        }

        $file->parse();
        $hmtx = $file->getData('hmtx');
        $map = $file->getUnicodeCharMap();
        $unitsPerEm = $file->getData('head', 'unitsPerEm');
        $file->close();

        if (! is_array($hmtx) || ! is_array($map) || ! is_numeric($unitsPerEm) || (float) $unitsPerEm <= 0.0) {
            throw new RuntimeException("The font file {$path} has no usable metrics.");
        }

        $advances = [];

        foreach ($hmtx as $glyph => $metrics) {
            $advances[(int) $glyph] = (float) (is_array($metrics) ? ($metrics[0] ?? 0) : $metrics);
        }

        return self::$glyphs[$path] = ['upm' => (float) $unitsPerEm, 'map' => array_map('intval', $map), 'advances' => $advances];
    }
}
