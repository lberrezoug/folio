<?php

use App\Documents\Blocks\RenderMode;
use App\Documents\DocumentRenderer;
use App\Documents\Pdf\PdfDocument;
use App\Documents\Pdf\PdfEngine;
use App\Documents\Pdf\PdfResult;
use App\Enums\ServiceUnit;
use App\Exceptions\TemplateRenderException;
use App\Models\Company;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Settings\IdentitySettings;
use Illuminate\Support\Facades\Storage;

function rendererDocument(array $blocks, bool $withQuote = true): Document
{
    $company = Company::factory()->create(['legal_name' => 'SARL Atlas Distribution']);
    $quote = null;

    if ($withQuote) {
        $quote = SalesDocument::factory()->create(['company_id' => $company->id, 'subject' => 'Remise à niveau']);
        SalesDocumentLine::factory()->create([
            'sales_document_id' => $quote->id, 'description' => 'Audit du parc', 'quantity' => '5', 'unit' => ServiceUnit::Day, 'unit_price' => '45000.00',
        ]);
    }

    return Document::factory()->create([
        'company_id' => $company->id,
        'sales_document_id' => $quote?->id,
        'title' => 'Proposition de test',
        'blocks' => $blocks,
    ]);
}

function rendererBlocks(string $style = 'theme'): array
{
    return [
        ['type' => 'cover', 'data' => [
            'style' => $style, 'kicker' => 'Proposition commerciale', 'title' => '[titre orienté résultat]',
            'client_line' => 'Pour {{ entreprise.raison_sociale }}', 'reference_line' => 'Réf. {{ devis.numero }}',
        ]],
        ['type' => 'text', 'data' => ['heading' => 'Votre situation', 'body' => '<p>Démarrage le [date], pour {{ entreprise.raison_sociale }}.</p>']],
        ['type' => 'pricing', 'data' => ['heading' => 'Investissement', 'intro' => 'Détail du devis {{ devis.numero }}.', 'new_page' => true]],
    ];
}

it('renders a cover then the inner pages', function () {
    $document = rendererDocument(rendererBlocks());

    $rendered = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Preview);

    expect(str_starts_with($rendered->pdf->bytes, '%PDF'))->toBeTrue()
        ->and($rendered->pdf->pageCount)->toBe(3)
        ->and($rendered->manualFields)->toBe(2)
        ->and($rendered->pricing?->lines)->toHaveCount(1);
});

it('counts the same fields to complete in the final render', function () {
    $document = rendererDocument(rendererBlocks());

    expect(app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Final)->manualFields)->toBe(2);
});

it('renders in each theme and each cover style', function (string $theme, string $style) {
    $identity = app(IdentitySettings::class);
    $identity->document_theme = $theme;
    $identity->save();
    $document = rendererDocument(rendererBlocks($style));

    $rendered = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Preview);

    expect($rendered->pdf->pageCount)->toBe(3);
})->with([
    ['cabinet', 'theme'],
    ['cabinet', 'technique'],
    ['technique', 'theme'],
    ['technique', 'cabinet'],
]);

it('renders without a linked quote or cover', function () {
    $document = rendererDocument([['type' => 'text', 'data' => ['body' => '<p>Pour {{ entreprise.raison_sociale }}.</p>']]], withQuote: false);

    $rendered = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Final);

    expect($rendered->pdf->pageCount)->toBe(1)
        ->and($rendered->pricing)->toBeNull()
        ->and($rendered->manualFields)->toBe(0);
});

it('ignores a block of unknown type in preview and refuses it in the final render', function () {
    $blocks = [['type' => 'disparu', 'data' => []], ['type' => 'text', 'data' => ['body' => '<p>Texte</p>']]];
    $document = rendererDocument($blocks, withQuote: false);
    $renderer = app(DocumentRenderer::class);

    expect($renderer->render($document, $blocks, RenderMode::Preview)->pdf->pageCount)->toBe(1)
        ->and(fn () => $renderer->render($document, $blocks, RenderMode::Final))->toThrow(TemplateRenderException::class);
});

it('tolerates malformed blocks', function () {
    $blocks = ['texte', ['type' => 'text'], ['data' => []], ['type' => 'text', 'data' => ['body' => ['pas une chaîne']]]];
    $document = rendererDocument($blocks, withQuote: false);

    expect(app(DocumentRenderer::class)->render($document, $blocks, RenderMode::Preview)->pdf->pageCount)->toBe(1);
});

it('draws an SVG logo on the cover', function () {
    Storage::fake('local');
    Storage::disk('local')->put('branding/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 60 40"><rect width="60" height="40" fill="#ffffff"/><circle cx="20" cy="20" r="12" fill="#B4622D"/></svg>');
    $identity = app(IdentitySettings::class);
    $identity->logo_dark_path = 'branding/logo.svg';
    $identity->save();
    $document = rendererDocument(rendererBlocks());

    $withLogo = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Final);
    $identity->logo_dark_path = null;
    $identity->save();
    $without = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Final);

    expect($withLogo->pdf->pageCount)->toBe(3)
        ->and(strlen($withLogo->pdf->bytes))->not->toBe(strlen($without->pdf->bytes));
});

it('falls back to the monogram when the engine cannot render the logo', function () {
    Storage::fake('local');
    Storage::disk('local')->put('branding/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>');
    $identity = app(IdentitySettings::class);
    $identity->logo_dark_path = 'branding/logo.svg';
    $identity->save();
    $document = rendererDocument(rendererBlocks());

    // Engine that fails as long as the cover contains an image.
    $real = app(PdfEngine::class);
    app()->instance(PdfEngine::class, new class($real) implements PdfEngine
    {
        public int $failures = 0;

        public function __construct(private readonly PdfEngine $real) {}

        public function render(PdfDocument $document): PdfResult
        {
            if (str_contains($document->coverHtml, '<img')) {
                $this->failures++;

                throw new RuntimeException('SVG illisible');
            }

            return $this->real->render($document);
        }
    });

    $rendered = app(DocumentRenderer::class)->render($document, $document->blocks, RenderMode::Final);

    expect($rendered->pdf->pageCount)->toBe(3)
        ->and(app(PdfEngine::class)->failures)->toBe(1);
});
