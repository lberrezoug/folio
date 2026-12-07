<?php

namespace App\Templates;

/**
 * The rich editor stores HTML: ">" and '"' become entities there,
 * which breaks Twig expressions. They are decoded inside {{ }} and
 * {% %} only; the sandbox then applies normally.
 */
final class TemplateSource
{
    private const ALLOWED_TAGS = '<p><br><strong><em><u><s><ul><ol><li><h1><h2><h3><h4><blockquote><table><thead><tbody><tr><th><td><hr>';

    public static function normalize(string $body): string
    {
        return (string) preg_replace_callback(
            '/\{[{%].*?[}%]\}/s',
            fn (array $m): string => html_entity_decode(strip_tags($m[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $body,
        );
    }

    /**
     * Rendered HTML (values already escaped) to plain text, for an e-mail:
     * a paragraph becomes a blank line, a line break stays a break.
     */
    public static function toPlainText(string $html): string
    {
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $html);
        $text = (string) preg_replace('#</(p|h[1-4]|ul|ol|table|blockquote)>#i', "\n\n", $text);
        $text = (string) preg_replace('#</(li|tr)>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t]+\n/', "\n", $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    public static function sanitizeHtml(string $html): string
    {
        $clean = strip_tags($html, self::ALLOWED_TAGS);

        // Any remaining tag is rewritten bare: "< p style=... >", "<p/style=...>" or "</p x>"
        // keep neither attributes nor spaces.
        return (string) preg_replace('/<\s*(\/?)\s*([a-zA-Z][a-zA-Z0-9]*)\b[^>]*>/', '<$1$2>', $clean);
    }
}
