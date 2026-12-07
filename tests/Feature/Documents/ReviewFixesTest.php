<?php

// Fixes from the code and security reviews of batch 1.
use App\Actions\Documents\CreateDocument;
use App\Actions\Documents\FinalizeDocument;
use App\Actions\Documents\ReviseDocument;
use App\Actions\Documents\SaveDocumentDraft;
use App\Actions\Documents\SendDocumentVersion;
use App\Documents\Blocks\BlockText;
use App\Documents\Blocks\RenderMode;
use App\Documents\Brand\BrandKitFactory;
use App\Documents\Pdf\PdfDocument;
use App\Documents\Pdf\PdfEngine;
use App\Documents\Pdf\PdfResult;
use App\Enums\DocumentStatus;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Documents\Pages\EditDocument;
use App\Mail\DocumentMail;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Models\User;
use App\Settings\IdentitySettings;
use App\Support\Branding\SvgSanitizer;
use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
});

it('lets no attribute survive, even with a malformed tag', function (string $html) {
    $clean = TemplateSource::sanitizeHtml($html);

    expect($clean)->not->toContain('style')->not->toContain('url(')->not->toContain('onclick');
})->with([
    'space after the angle bracket' => ['< p style="background-image:url(https://exemple.test/x.png)">texte</p>'],
    'line break inside the tag' => ["<p\nstyle=\"background:url(file:///etc/passwd)\">texte</p>"],
    'slash' => ['<p/style="color:red" onclick="x()">texte</p>'],
    'closing tag with an attribute' => ['<p>texte</p style="x">'],
]);

it('keeps the allowed formatting after cleaning', function () {
    expect(TemplateSource::sanitizeHtml('<p class="a"><strong>Gras</strong> et <em>italique</em><br><ul><li>un</li></ul></p>'))
        ->toBe('<p><strong>Gras</strong> et <em>italique</em><br><ul><li>un</li></ul></p>');
});

it('removes embedded images from an SVG logo', function () {
    $clean = SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10"><image xlink:href="/etc/secret.png" width="10" height="10"/><image href="data:image/png;base64,AAAA" width="1" height="1"></image><rect width="10" height="10"/></svg>');

    expect($clean)->toContain('<rect')->not->toContain('<image')->not->toContain('secret');
});

it('only embeds in a PDF a logo from the brand kit folder', function () {
    $outside = UploadedFile::fake()->image('piece.png', 40, 40)->storeAs('payment-proofs', 'piece.png', 'local');
    $identity = app(IdentitySettings::class);
    $identity->logo_path = $outside;
    $identity->logo_dark_path = '../'.$outside;
    $identity->save();

    $brand = app(BrandKitFactory::class)->make();

    expect($brand->logo)->toBeNull()->and($brand->logoOnDark)->toBeNull();
});

it('counts a long field to complete or one placed in the document title', function () {
    $text = new BlockText(new TemplateRenderer);
    $text->plain('['.str_repeat('contexte à décrire ', 20).']', [], RenderMode::Final);
    expect($text->manualFieldCount())->toBe(1);

    $document = proposalReadyDocument();
    $document->update(['title' => 'Proposition [client]']);

    expect(fn () => app(FinalizeDocument::class)->handle($document))->toThrow(DocumentException::class, '1 champ');
});

it('refuses to delete a reopened draft, in permissions as on screen', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $document = proposalReadyDocument();
    app(FinalizeDocument::class)->handle($document);
    app(ReviseDocument::class)->handle($document);

    expect($owner->can('delete', $document->fresh()))->toBeFalse();

    $this->actingAs($owner);
    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])->assertActionHidden('delete');
});

it('refuses to delete a quote attached to a proposal', function () {
    $owner = User::factory()->create();
    $quote = SalesDocument::factory()->create();
    Document::factory()->create(['company_id' => $quote->company_id, 'sales_document_id' => $quote->id]);

    expect($owner->can('delete', $quote))->toBeFalse()
        ->and(fn () => $quote->delete())->toThrow(LockedDocumentException::class)
        ->and(SalesDocument::find($quote->id))->not->toBeNull();
});

it('keeps only one cached preview per document', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $document = Document::factory()->create();
    $url = route('filament.app.documents.preview', ['document' => $document]);
    Cache::flush();

    $this->actingAs($owner)->get($url)->assertOk();
    $first = Cache::get('document-preview:'.$document->id);
    $document->update(['title' => 'Autre titre']);
    $this->actingAs($owner)->get($url)->assertOk();
    $second = Cache::get('document-preview:'.$document->id);

    expect($first['fingerprint'])->not->toBe($second['fingerprint'])
        ->and(array_keys($second))->toBe(['fingerprint', 'bytes', 'manual']);
});

it('refuses to finalise a draft modified during rendering, without leaving a file', function () {
    $document = proposalReadyDocument();
    $real = app(PdfEngine::class);
    app()->instance(PdfEngine::class, new class($real, $document->id) implements PdfEngine
    {
        public function __construct(private readonly PdfEngine $real, private readonly int $id) {}

        public function render(PdfDocument $document): PdfResult
        {
            // Another tab saves the draft while this one renders the PDF.
            Document::query()->whereKey($this->id)->update(['title' => 'Modifié entre-temps']);

            return $this->real->render($document);
        }
    });

    expect(fn () => app(FinalizeDocument::class)->handle($document))->toThrow(LockedDocumentException::class)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and($document->fresh()->status)->toBe(DocumentStatus::Draft)
        ->and($document->versions()->count())->toBe(0);
});

it('refuses to save the draft of a document finalised in the meantime', function () {
    $document = proposalReadyDocument();
    $stale = Document::query()->findOrFail($document->id);
    app(FinalizeDocument::class)->handle($document);
    $frozen = $document->fresh()->blocks;

    expect(fn () => app(SaveDocumentDraft::class)->handle($stale, ['title' => 'Trop tard', 'blocks' => [['type' => 'text', 'data' => ['body' => '<p>Trop tard</p>']]]]))
        ->toThrow(LockedDocumentException::class)
        ->and($document->fresh()->blocks)->toBe($frozen);
});

it('reports an unknown block type at finalisation as a template error', function () {
    $document = proposalReadyDocument([['type' => 'disparu', 'data' => []], ['type' => 'text', 'data' => ['body' => '<p>Texte</p>']]]);

    app(FinalizeDocument::class)->handle($document);
})->throws(TemplateRenderException::class);

it('refuses to send the version of a document reopened as a draft', function () {
    Mail::fake();
    $document = proposalReadyDocument();
    $version = app(FinalizeDocument::class)->handle($document);
    app(ReviseDocument::class)->handle($document);

    expect(fn () => app(SendDocumentVersion::class)->handle($version->fresh(), 'client@atlas.dz', 'Objet', 'Corps'))
        ->toThrow(DocumentException::class, 'finalisé');
    Mail::assertNothingQueued();
});

it('rechecks the PDF checksum at the moment the e-mail leaves', function () {
    $version = app(FinalizeDocument::class)->handle(proposalReadyDocument());
    $mail = new DocumentMail($version, 'Objet', 'Corps');
    Storage::disk('local')->put($version->pdf_path, '%PDF-1.4 altéré après la mise en file');

    $read = function () use ($mail): void {
        $mail->attachments()[0]->attachWith(fn () => null, fn (Closure $resolver) => $resolver());
    };

    expect($read)->toThrow(DocumentException::class);
});

it('rate-limits the public logo route', function () {
    $middleware = Route::getRoutes()->getByName('brand.logo')->gatherMiddleware();

    expect(collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, 'throttle:')))->toBeTrue();
});

it('keeps CreateDocument usable after these fixes', function () {
    $this->artisan('folio:templates:import')->assertSuccessful();
    $document = app(CreateDocument::class)->handle(SalesDocument::factory()->create(), Template::forKey('proposition-commerciale'));

    expect($document->status)->toBe(DocumentStatus::Draft);
});
