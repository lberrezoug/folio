<?php

use App\Documents\Pdf\PdfDocument;
use App\Documents\Pdf\PdfEngine;
use App\Documents\Pdf\PdfResult;
use App\Filament\Resources\Documents\Pages\EditDocument;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function previewUrl(Document $document): string
{
    return route('filament.app.documents.preview', ['document' => $document]);
}

function previewOwner(): User
{
    return User::factory()->withAppAuthentication()->create();
}

/** Fake engine: counts renders, returns a minimal PDF. */
function countingEngine(): object
{
    $engine = new class implements PdfEngine
    {
        public int $renders = 0;

        public function render(PdfDocument $document): PdfResult
        {
            $this->renders++;

            return new PdfResult('%PDF-1.4 factice '.$this->renders, 2, 'factice');
        }
    };

    app()->instance(PdfEngine::class, $engine);

    return $engine;
}

it('redirects a guest to the login', function () {
    $this->get(previewUrl(Document::factory()->create()))->assertRedirect();
});

it('refuses the preview without configured two-factor authentication', function () {
    $response = $this->actingAs(User::factory()->create())->get(previewUrl(Document::factory()->create()));

    expect($response->status())->not->toBe(200)
        ->and($response->headers->get('Content-Type'))->not->toBe('application/pdf');
});

it('refuses the preview to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get(previewUrl(Document::factory()->create()))
        ->assertForbidden();
});

it('serves the draft PDF with the number of fields to complete', function () {
    $document = Document::factory()->create(['blocks' => [
        ['type' => 'text', 'data' => ['heading' => 'Contexte', 'body' => '<p>Démarrage le [date], livraison le [date].</p>']],
    ]]);

    $response = $this->actingAs(previewOwner())->get(previewUrl($document));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Manual-Fields', '2')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

it('renders a draft only once while unchanged, and again after a change', function () {
    $engine = countingEngine();
    $document = Document::factory()->create();
    $this->actingAs(previewOwner());

    $this->get(previewUrl($document))->assertOk();
    $this->get(previewUrl($document))->assertOk();
    expect($engine->renders)->toBe(1);

    $document->update(['blocks' => [['type' => 'text', 'data' => ['body' => '<p>Autre texte.</p>']]]]);
    $this->get(previewUrl($document->fresh()))->assertOk();
    expect($engine->renders)->toBe(2);

    $document->company->update(['legal_name' => 'Nouveau nom']);
    $this->get(previewUrl($document->fresh()))->assertOk();
    expect($engine->renders)->toBe(3);
});

it('flags a draft that does not render, without a server error', function () {
    $document = Document::factory()->create(['blocks' => [['type' => 'text', 'data' => ['body' => '<p>{{ inconnu.x }}</p>']]]]);

    $response = $this->actingAs(previewOwner())->get(previewUrl($document));

    $response->assertStatus(422);
    expect(rawurldecode((string) $response->headers->get('X-Preview-Error')))->toContain('inconnu');
});

it('serves the exact file of the latest version of a finalised document', function () {
    Storage::fake('local');
    $document = Document::factory()->finalized()->create();
    Storage::disk('local')->put('documents/v2.pdf', '%PDF-1.4 version deux');
    DocumentVersion::factory()->create([
        'document_id' => $document->id, 'version' => 2,
        'pdf_path' => 'documents/v2.pdf', 'pdf_sha256' => hash('sha256', '%PDF-1.4 version deux'),
    ]);

    $response = $this->actingAs(previewOwner())->get(previewUrl($document));

    $response->assertOk()->assertHeader('X-Manual-Fields', '0');
    expect($response->getContent())->toBe('%PDF-1.4 version deux');
});

it('refuses to serve a tampered or missing version file', function () {
    Storage::fake('local');
    $document = Document::factory()->finalized()->create();
    $version = $document->latestVersion();
    $this->actingAs(previewOwner());

    $this->get(previewUrl($document))->assertNotFound();

    Storage::disk('local')->put($version->pdf_path, '%PDF-1.4 altéré');
    $this->get(previewUrl($document))->assertStatus(409);
});

it('autosaves the draft and notifies the preview', function () {
    $this->actingAs(previewOwner());
    $document = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->set('data.title', 'Titre saisi')
        ->set('data.blocks', ['a' => ['type' => 'text', 'data' => ['body' => '<p>Texte saisi.</p>']]])
        ->call('autosave')
        ->assertDispatched('document-saved')
        ->assertNotNotified();

    expect($document->fresh()->title)->toBe('Titre saisi')
        ->and($document->fresh()->blocks)->toBe([['type' => 'text', 'data' => ['body' => '<p>Texte saisi.</p>']]]);
});

it('does not reload the preview when autosave changes nothing', function () {
    $this->actingAs(previewOwner());
    $document = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->call('autosave')
        ->assertNotDispatched('document-saved')
        ->assertNotDispatched('document-save-failed');
});

it('does not autosave an input that does not compile', function () {
    $this->actingAs(previewOwner());
    $document = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->set('data.blocks', ['a' => ['type' => 'text', 'data' => ['body' => '<p>{{ devis.nu</p>']]])
        ->call('autosave')
        ->assertDispatched('document-save-failed')
        ->assertNotDispatched('document-saved');

    expect($document->fresh()->blocks)->toBe($document->blocks);
});

it('shows the viewer on the edit and view pages', function () {
    $this->actingAs(previewOwner());
    $draft = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $draft->getRouteKey()])
        ->assertSeeHtml('data-document-preview')
        ->assertSeeHtml(previewUrl($draft));
});

it('serves pdf.js and the viewer from the same origin', function () {
    expect(is_file(public_path('js/pdfjs/pdf.min.js')))->toBeTrue()
        ->and(hash_file('sha256', public_path('js/pdfjs/pdf.min.js')))->toBe('44ec6f011027ee77791386b66c14876a5fc29e20bf0433c07c6726fff7212b72')
        ->and(hash_file('sha256', public_path('js/pdfjs/pdf.worker.min.js')))->toBe('bd88805178a26c729db8c0107a5b630cb900ec070f4d8c7529a3e45530afd41d')
        ->and(file_get_contents(public_path('js/document-preview.js')))->not->toContain('http://')->not->toContain('https://');
});

it('lets Livewire receive the content of a rich editor placed in a block', function () {
    // Real path sent by the browser for bold text in a two-level list.
    $path = 'data.blocks.3c41f124-013a-4129-8216-c515cac4c778.data.body.content.0.content.0.content.1.content.0.content.0.content.0.marks.0.attrs.href';

    expect(config('livewire.payload.max_nesting_depth'))->toBeGreaterThanOrEqual(count(explode('.', $path)))
        ->and(config('livewire.payload.max_size'))->toBe(1024 * 1024)
        ->and(config('livewire.payload.max_calls'))->toBe(50)
        ->and(config('livewire.navigate'))->not->toBeNull();
});
