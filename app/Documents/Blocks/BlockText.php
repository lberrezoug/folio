<?php

namespace App\Documents\Blocks;

use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;

/**
 * Mandatory passage for any text entered in a block: sandboxed Twig, then sanitizing.
 *
 * Fields to fill in by hand, written `[...]` in the text, are surrounded by markers
 * before Twig rendering. Only those that survive rendering are counted: a `[...]` brought by
 * a variable, or placed in a discarded `{% if %}` branch, does not count.
 *
 * One instance serves a single document render: it accumulates the number of remaining fields.
 */
final class BlockText
{
    // Private-use characters: absent from normal text, stripped from any input.
    public const OPEN = "\u{E000}";

    public const CLOSE = "\u{E001}";

    // Tokens standing in for Twig tags while searching for fields.
    private const TOKEN_OPEN = "\u{E002}";

    private const TOKEN_CLOSE = "\u{E003}";

    private const RESERVED = [self::OPEN, self::CLOSE, self::TOKEN_OPEN, self::TOKEN_CLOSE];

    public const MANUAL_FIELD = '/\[([^\[\]\n]{1,500})\]/u';

    /**
     * Number of `[...]` fields in a plain text (title, e-mail) that does not go through a block.
     */
    public static function countIn(string $text): int
    {
        return (int) preg_match_all(self::MANUAL_FIELD, $text);
    }

    private int $manualFields = 0;

    public function __construct(private readonly TemplateRenderer $renderer) {}

    /**
     * Rich text: returns HTML limited to formatting tags, without any attribute.
     *
     * @param  array<string, array<string, string>>  $twig
     */
    public function rich(string $source, array $twig, RenderMode $mode): string
    {
        $html = TemplateSource::sanitizeHtml($this->renderer->render($this->mark($source), $twig));

        return $this->reveal($html, $mode);
    }

    /**
     * Plain text (title, label): returns text escaped for HTML.
     *
     * @param  array<string, array<string, string>>  $twig
     */
    public function plain(string $source, array $twig, RenderMode $mode): string
    {
        $text = $this->renderer->render($this->mark($source), $twig, html: false);

        return $this->reveal(e($text), $mode);
    }

    public function manualFieldCount(): int
    {
        return $this->manualFields;
    }

    /**
     * Surrounds the `[...]` of the text with markers. A Twig expression or statement may be
     * inside a field ("[Titre pour {{ entreprise.raison_sociale }}]"): during
     * the search, each is replaced by a bracket-free token, then put back.
     */
    private function mark(string $source): string
    {
        $source = TemplateSource::normalize(str_replace(self::RESERVED, '', $source));
        $twig = [];

        $flat = (string) preg_replace_callback(
            '/\{\{.*?\}\}|\{%.*?%\}|\{#.*?#\}/s',
            function (array $match) use (&$twig): string {
                $twig[] = $match[0];

                return self::TOKEN_OPEN.(count($twig) - 1).self::TOKEN_CLOSE;
            },
            $source,
        );

        $flat = (string) preg_replace(self::MANUAL_FIELD, self::OPEN.'[$1]'.self::CLOSE, $flat);

        return (string) preg_replace_callback(
            '/'.self::TOKEN_OPEN.'(\d+)'.self::TOKEN_CLOSE.'/u',
            fn (array $match): string => $twig[(int) $match[1]] ?? '',
            $flat,
        );
    }

    /**
     * Counts the fields still present after rendering (complete marker pairs), then
     * highlights them in preview or removes the markers. A lone marker, for example because
     * the other was in a discarded `{% if %}` branch, is simply removed.
     */
    private function reveal(string $html, RenderMode $mode): string
    {
        $pair = '/'.self::OPEN.'(.*?)'.self::CLOSE.'/su';
        $this->manualFields += (int) preg_match_all($pair, $html);

        if ($mode === RenderMode::Preview) {
            $html = (string) preg_replace($pair, '<span class="champ-manuel">$1</span>', $html);
        }

        return str_replace(self::RESERVED, '', $html);
    }
}
