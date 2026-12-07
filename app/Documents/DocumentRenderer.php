<?php

namespace App\Documents;

use App\Documents\Blocks\BlockRegistry;
use App\Documents\Blocks\BlockText;
use App\Documents\Blocks\DocumentContext;
use App\Documents\Blocks\PricingSnapshot;
use App\Documents\Blocks\RenderMode;
use App\Documents\Blocks\Types\CoverBlock;
use App\Documents\Brand\BrandKitFactory;
use App\Documents\Pdf\PdfDocument;
use App\Documents\Pdf\PdfEngine;
use App\Exceptions\TemplateRenderException;
use App\Models\Document;
use App\Pdf\PdfTypography;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateRenderer;
use App\Templates\VariableCatalog;
use Closure;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Single render chain for a block-based document, for the preview as well as the final PDF:
 * each block is resolved then rendered by its view, the cover separately, all handed to the PDF engine.
 */
final class DocumentRenderer
{
    public function __construct(
        private readonly PdfEngine $engine,
        private readonly BlockRegistry $registry,
        private readonly ContextBuilder $contexts,
        private readonly BrandKitFactory $brands,
        private readonly TemplateRenderer $twig,
        private readonly PdfTypography $typography,
    ) {}

    /**
     * @param  list<array{type: string, data: array<string, mixed>}>|array<int, mixed>  $blocks
     * @param  PricingSnapshot|null  $pricing  frozen pricing; otherwise, that of the linked quote
     */
    public function render(Document $document, array $blocks, RenderMode $mode, ?PricingSnapshot $pricing = null): RenderedDocument
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($document, $blocks, $mode, $pricing): RenderedDocument {
            $quote = $document->quote;
            $context = $this->context($document, $mode, $pricing);
            $pricing = $context->pricing;

            $compose = fn (DocumentContext $context): PdfDocument => $this->compose(
                $blocks,
                $context,
                title: $document->title,
                headerLeft: $document->title.' — '.$document->company->legal_name,
                headerRight: (string) $quote?->number,
            );

            $composed = $this->composeOrFail($compose, $context);

            try {
                $pdf = $this->engine->render($composed);
            } catch (Throwable $e) {
                if (! $context->brand->hasLogo()) {
                    throw $e;
                }

                // A logo the engine cannot draw (complex SVG) must not prevent
                // producing the document: it is rendered with the monogram.
                Log::warning('PDF rendering failed with the logo, retrying with the monogram.', ['error' => $e->getMessage()]);

                $context = new DocumentContext($context->twig, $context->brand->withoutLogos(), $context->pricing, $mode, new BlockText($this->twig));
                $pdf = $this->engine->render($this->composeOrFail($compose, $context));
            }

            // The title appears in the page header: its fields to fill in count too.
            $manualFields = $context->text->manualFieldCount() + BlockText::countIn($document->title);

            return new RenderedDocument($pdf, $manualFields, $pricing);
        }, $document->documentLocale());
    }

    /**
     * Assembles the document; an invalid block list is a template error, not an outage.
     *
     * @param  Closure(DocumentContext): PdfDocument  $compose
     *
     * @throws TemplateRenderException
     */
    private function composeOrFail(Closure $compose, DocumentContext $context): PdfDocument
    {
        try {
            return $compose($context);
        } catch (InvalidArgumentException $e) {
            throw TemplateRenderException::invalidBlocks($e->getMessage());
        }
    }

    /**
     * Fingerprint of everything that goes into the preview render: blocks, title, quote and
     * customer data, pricing, brand kit. Two equal fingerprints give the same PDF.
     *
     * @param  array<int, mixed>  $blocks
     */
    public function fingerprint(Document $document, array $blocks): string
    {
        $context = $this->context($document, RenderMode::Preview, null);

        return hash('sha256', serialize([
            $blocks,
            $document->title,
            $document->company->legal_name,
            $document->quote?->number,
            $context->twig,
            $context->pricing?->toArray(),
            get_object_vars($context->brand),
        ]));
    }

    private function context(Document $document, RenderMode $mode, ?PricingSnapshot $pricing): DocumentContext
    {
        $quote = $document->quote;

        return new DocumentContext(
            twig: $quote !== null
                ? $this->contexts->forSalesDocument($quote)
                : $this->contexts->forCompany($document->company, $document->contact),
            brand: $this->brands->make(),
            pricing: $pricing ?? ($quote !== null ? PricingSnapshot::fromQuote($quote) : null),
            mode: $mode,
            text: new BlockText($this->twig),
        );
    }

    /**
     * Checks that a block list renders on the example data of the variable catalog:
     * known types, texts that compile. No PDF is produced.
     *
     * @param  array<int, mixed>  $blocks
     *
     * @throws TemplateRenderException
     */
    public function assertRenders(array $blocks): void
    {
        if ($blocks === []) {
            throw TemplateRenderException::invalidBlocks('il faut au moins un bloc.');
        }

        $context = new DocumentContext(
            twig: VariableCatalog::sample(),
            brand: $this->brands->make(),
            pricing: null,
            mode: RenderMode::Final,
            text: new BlockText($this->twig),
        );

        try {
            $this->compose($blocks, $context, title: 'Vérification');
        } catch (InvalidArgumentException $e) {
            throw TemplateRenderException::invalidBlocks($e->getMessage());
        }
    }

    /**
     * Assembles the document ready for the engine. Also used to check that a template renders
     * on example data.
     *
     * @param  array<int, mixed>  $blocks
     */
    public function compose(array $blocks, DocumentContext $context, string $title, string $headerLeft = '', string $headerRight = ''): PdfDocument
    {
        $brand = $context->brand;
        $cover = '';
        $body = '';
        $background = '#ffffff';
        $section = 0;

        foreach ($blocks as $block) {
            $key = is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : '';

            if (! $this->registry->has($key)) {
                // Block of a removed type: the preview continues, finalization refuses.
                if ($context->mode === RenderMode::Final) {
                    throw new InvalidArgumentException("Type de bloc inconnu : {$key}");
                }

                continue;
            }

            $type = $this->registry->get($key);
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $variables = $type->resolve($data, $context) + ['brand' => $brand];

            if (filled((string) ($variables['heading'] ?? ''))) {
                $variables['sectionNumber'] = sprintf('%02d', ++$section);
            }

            $html = view($type->view($data, $context), $variables)->render();

            if ($type instanceof CoverBlock) {
                if ($cover === '') {
                    $cover = $html;
                    $background = $type->background($data, $context);
                }

                continue;
            }

            $body .= (($data['new_page'] ?? false) === true && $body !== '' ? '<pagebreak />' : '').$html;
        }

        // Theme fonts, or the text and heading fonts chosen in Settings > Documents.
        $fonts = $this->typography->mpdfFonts($brand->theme);
        $files = PdfTypography::filesOf($fonts);
        $spaces = fn (string $html): string => $this->typography->withSupportedSpaces($html, $files);

        return new PdfDocument(
            title: $title,
            css: view($brand->theme->view(), ['brand' => $brand])->render(),
            coverHtml: $spaces($cover),
            bodyHtml: $spaces($body),
            headerHtml: $spaces(view('documents.layouts.header', ['left' => $headerLeft, 'right' => $headerRight])->render()),
            footerHtml: $spaces(view('documents.layouts.footer', ['left' => $brand->footerText])->render()),
            coverBackground: $background,
            fonts: $fonts,
        );
    }
}
