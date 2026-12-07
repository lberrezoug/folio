<?php

namespace App\Support\Branding;

use enshrined\svgSanitize\Sanitizer;

/**
 * Sanitizes an SVG logo: scripts, event handlers, foreign content and remote
 * references are removed. Returns null if the content is not a usable SVG.
 *
 * An SVG is code: it is sanitized when saved, and again every time it is
 * served or placed in a PDF, so that a file dropped in by other means stays harmless.
 */
final class SvgSanitizer
{
    public const MAX_BYTES = 512 * 1024;

    public const MIME = 'image/svg+xml';

    public static function clean(string $content): ?string
    {
        if ($content === '' || strlen($content) > self::MAX_BYTES || stripos($content, '<svg') === false) {
            return null;
        }

        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->removeXMLTag(true);
        $sanitizer->minify(true);

        $clean = $sanitizer->sanitize($content);

        if (is_string($clean)) {
            // A logo has no need to embed an image: a reference to a local file would be read by the PDF engine.
            $clean = (string) preg_replace('#<image\b[^>]*?(?:/>|>.*?</image\s*>)#is', '', $clean);
        }

        return is_string($clean) && stripos($clean, '<svg') !== false ? $clean : null;
    }

    /**
     * Is a file on the disk presented as an SVG? (detected type or extension)
     */
    public static function looksLikeSvg(string $path, ?string $mime): bool
    {
        return in_array($mime, [self::MIME, 'image/svg'], true)
            || strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg';
    }
}
