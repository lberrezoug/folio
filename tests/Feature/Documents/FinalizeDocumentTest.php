<?php

use App\Actions\Documents\FinalizeDocument;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Documents\Pages\EditDocument;
use App\Filament\Resources\Documents\Pages\ViewDocument;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\SalesDocument;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
});

function finalizeOwner(): User
{
    return User::factory()->withAppAuthentication()->create();
}

it('finalises a document: PDF stored, checksum, version 1, document locked', function () {
    $document = proposalReadyDocument();
    $owner = finalizeOwner();

    $version = app(FinalizeDocument::class)->handle($document, $owner);

    $bytes = Storage::disk('local')->get($version->pdf_path);
    expect($version->version)->toBe(1)
        ->and($version->pdf_path)->toStartWith("documents/{$document->id}/")->toEndWith('.pdf')
        ->and(str_starts_with($bytes, '%PDF'))->toBeTrue()
        ->and($version->pdf_sha256)->toBe(hash('sha256', $bytes))
        ->and($version->pdf_size)->toBe(strlen($bytes))
        ->and($version->page_count)->toBeGreaterThanOrEqual(2)
        ->and($version->engine)->toBe('mpdf')
        ->and($version->finalized_by)->toBe($owner->id)
        ->and($version->finalized_at)->not->toBeNull()
        ->and($version->blocks)->toBe($document->blocks)
        ->and($version->pricing['number'])->toBe('DEV-2026-014')
        ->and($version->pricing['total_raw'])->toBe('225000.00')
        ->and($document->fresh()->status)->toBe(DocumentStatus::Finalized);
});

it('refuses to finalise while fields remain to be completed', function () {
    $document = proposalReadyDocument([
        ['type' => 'text', 'data' => ['body' => '<p>Démarrage le [date], acompte de [40] %.</p>']],
    ]);

    expect(fn () => app(FinalizeDocument::class)->handle($document))
        ->toThrow(DocumentException::class, '2 champs')
        ->and(DocumentVersion::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and($document->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('refuses to finalise a proposal whose quote is not issued', function () {
    $quote = SalesDocument::factory()->create();
    $document = proposalReadyDocument(quote: $quote);

    expect(fn () => app(FinalizeDocument::class)->handle($document))
        ->toThrow(DocumentException::class, 'devis')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses to finalise a draft that does not render', function () {
    $document = proposalReadyDocument([['type' => 'text', 'data' => ['body' => '<p>{{ inconnu.x }}</p>']]]);

    app(FinalizeDocument::class)->handle($document);
})->throws(TemplateRenderException::class);

it('freezes the prices: changing the quote afterwards does not change the version', function () {
    $quote = proposalIssuedQuote();
    $version = app(FinalizeDocument::class)->handle(proposalReadyDocument(quote: $quote));

    $quote->forceFill(['total' => '999999.00'])->saveQuietly();

    expect($version->fresh()->pricing['total_raw'])->toBe('225000.00')
        ->and($version->fresh()->pricing['lines'])->toHaveCount(1);
});

it('does not finalise the same draft twice', function () {
    $document = proposalReadyDocument();
    $stale = Document::query()->findOrFail($document->id);
    app(FinalizeDocument::class)->handle($document);

    expect(fn () => app(FinalizeDocument::class)->handle($stale))->toThrow(LockedDocumentException::class)
        ->and(DocumentVersion::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
});

it('deletes the written file if saving the version fails', function () {
    $document = proposalReadyDocument();
    DocumentVersion::creating(fn () => throw new RuntimeException('panne'));

    expect(fn () => app(FinalizeDocument::class)->handle($document))->toThrow(RuntimeException::class, 'panne')
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and($document->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('downloads the finalised PDF, byte for byte', function () {
    $version = app(FinalizeDocument::class)->handle(proposalReadyDocument());

    $response = $this->actingAs(finalizeOwner())->get(route('filament.app.documents.versions.download', ['version' => $version]));

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('Proposition-DEV-2026-014-v1.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(hash('sha256', $response->getContent()))->toBe($version->pdf_sha256);
});

it('refuses to download a tampered file, to the accountant, and without MFA', function () {
    $version = app(FinalizeDocument::class)->handle(proposalReadyDocument());
    $url = route('filament.app.documents.versions.download', ['version' => $version]);

    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())->get($url)->assertForbidden();
    expect($this->actingAs(User::factory()->create())->get($url)->status())->not->toBe(200);

    Storage::disk('local')->put($version->pdf_path, '%PDF-1.4 altéré');
    $this->actingAs(finalizeOwner())->get($url)->assertStatus(409);

    Storage::disk('local')->delete($version->pdf_path);
    $this->actingAs(finalizeOwner())->get($url)->assertNotFound();
});

it('finalises from the edit page, after saving the current input', function () {
    $this->actingAs(finalizeOwner());
    $document = proposalReadyDocument();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->set('data.title', 'Proposition Atlas — finale')
        ->callAction('finalize')
        ->assertNotified('Document finalisé (version 1)');

    expect($document->fresh()->status)->toBe(DocumentStatus::Finalized)
        ->and($document->fresh()->title)->toBe('Proposition Atlas — finale');
});

it('explains why finalisation is refused', function () {
    $this->actingAs(finalizeOwner());
    $document = proposalReadyDocument([['type' => 'text', 'data' => ['body' => '<p>Le [date].</p>']]]);

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->callAction('finalize')
        ->assertNotified('Il reste 1 champ [...] à compléter avant de finaliser.');

    expect($document->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('offers the download on a finalised document only', function () {
    $this->actingAs(finalizeOwner());
    $draft = proposalReadyDocument();
    $finalized = proposalReadyDocument(quote: proposalIssuedQuote('DEV-2026-015'));
    app(FinalizeDocument::class)->handle($finalized);

    Livewire::test(EditDocument::class, ['record' => $draft->getRouteKey()])
        ->assertActionVisible('finalize')
        ->assertActionHidden('download');
    Livewire::test(ViewDocument::class, ['record' => $finalized->getRouteKey()])
        ->assertActionHidden('finalize')
        ->assertActionVisible('download');
});
