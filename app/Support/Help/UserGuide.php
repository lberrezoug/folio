<?php

namespace App\Support\Help;

use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * Renders help topics (resources/help/<locale>/<theme>/<topic>.md, see HelpCatalog): raw HTML removed,
 * unsafe links refused, anchors on level 2 headings and local images
 * (`captures/xxx.png`) rewritten to the authenticated screenshots route.
 */
final class UserGuide
{
    /** Screenshots shared by every language, relative to the project root (shipped in the image). */
    public const CAPTURES = 'resources/help/captures';

    /** Accepted screenshot name: lowercase letters, digits, hyphens, png/jpg extension. */
    public const CAPTURE_PATTERN = '[a-z0-9][a-z0-9-]*\.(png|jpg)';

    public static function render(string $markdown): string
    {
        $document = self::parse($markdown);

        return (string) self::renderer()->renderDocument($document);
    }

    private static function parse(string $markdown): Document
    {
        $document = (new MarkdownParser(self::environment()))->parse($markdown);

        foreach ($document->iterator() as $node) {
            if ($node instanceof Heading && $node->getLevel() === 2) {
                $node->data->set('attributes/id', Str::slug(self::plainText($node)));
            }

            if ($node instanceof Image && preg_match('#^captures/('.self::CAPTURE_PATTERN.')$#', $node->getUrl(), $m)) {
                $node->setUrl(route('help.capture', ['name' => $m[1]], false));
            }
        }

        return $document;
    }

    private static function plainText(Node $node): string
    {
        $text = '';

        foreach ($node->iterator() as $child) {
            if ($child instanceof Text) {
                $text .= $child->getLiteral();
            }
        }

        return $text;
    }

    private static function environment(): Environment
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);

        return $environment;
    }

    private static function renderer(): HtmlRenderer
    {
        return new HtmlRenderer(self::environment());
    }
}
