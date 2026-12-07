<?php

namespace App\Support\Branding;

/**
 * The stamp and signature image of the identity: one PNG, ideally with a transparent background.
 * It is decoded and written again when saved, which drops every metadata chunk and anything
 * hidden in the file, and a too large image is shrunk.
 */
final class StampImage
{
    /** Longest side kept, in pixels (a 6 cm stamp stays sharp at 300 dpi). */
    public const MAX_SIDE = 1200;

    /** Images beyond this side are refused before being decoded (memory). */
    private const MAX_INPUT_SIDE = 4000;

    private const SIGNATURE = "\x89PNG\r\n\x1a\n";

    public static function looksLikePng(string $bytes): bool
    {
        return str_starts_with($bytes, self::SIGNATURE);
    }

    /**
     * The image written again as a PNG, or null when the content is not a usable PNG.
     */
    public static function clean(string $bytes): ?string
    {
        if (! self::looksLikePng($bytes)) {
            return null;
        }

        $size = @getimagesizefromstring($bytes);

        if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] < 1 || $size[1] < 1 || max($size[0], $size[1]) > self::MAX_INPUT_SIDE) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        [$width, $height] = [imagesx($image), imagesy($image)];

        if (max($width, $height) > self::MAX_SIDE) {
            $scaled = imagescale($image, $width >= $height ? self::MAX_SIDE : (int) round($width * self::MAX_SIDE / $height), $height > $width ? self::MAX_SIDE : (int) round($height * self::MAX_SIDE / $width));

            if ($scaled === false) {
                return null;
            }

            $image = $scaled;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $written = imagepng($image);
        $clean = (string) ob_get_clean();

        return $written && $clean !== '' ? $clean : null;
    }

    /**
     * Whether the PNG has an alpha channel or a transparency chunk: without one, the image hides
     * what is under it on the page.
     */
    public static function hasTransparency(string $bytes): bool
    {
        if (! self::looksLikePng($bytes) || strlen($bytes) < 26) {
            return false;
        }

        $colorType = ord($bytes[25]);

        return $colorType === 4 || $colorType === 6 || str_contains($bytes, 'tRNS');
    }
}
