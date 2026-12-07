<?php

use App\Actions\Documents\FinalizeDocument;
use App\Actions\Documents\ReviseDocument;
use App\Actions\Documents\SaveDocumentDraft;
use App\Enums\DocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Filament\Resources\Documents\Pages\ViewDocument;
use App\Filament\Resources\Documents\RelationManagers\VersionsRelationManager;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
});

it('refuses to revise a draft', function () {
    app(ReviseDocument::class)->handle(proposalReadyDocument());
})->throws(LockedDocumentException::class);

it('reopens a finalised document with the blocks of its latest version', function () {
    $document = proposalReadyDocument();
    $version = app(FinalizeDocument::class)->handle($document);

    $revised = app(ReviseDocument::class)->handle($document);

    expect($revised->status)->toBe(DocumentStatus::Draft)
        ->and($revised->blocks)->toBe($version->blocks)
        ->and($revised->versions)->toHaveCount(1);
});

it('creates version 2 at the next finalisation, without touching version 1', function () {
    $document = proposalReadyDocument();
    $first = app(FinalizeDocument::class)->handle($document);
    $firstBytes = Storage::disk('local')->get($first->pdf_path);

    app(ReviseDocument::class)->handle($document);
    app(SaveDocumentDraft::class)->handle($document->refresh(), [
        'title' => $document->title,
        'blocks' => [...$document->blocks, ['type' => 'callout', 'data' => ['title' => 'Mise à jour', 'body' => '<p>Planning décalé d\'une semaine.</p>']]],
    ]);
    $second = app(FinalizeDocument::class)->handle($document->refresh());

    expect($second->version)->toBe(2)
        ->and($second->pdf_path)->not->toBe($first->pdf_path)
        ->and($second->pdf_sha256)->not->toBe($first->pdf_sha256)
        ->and(array_column($second->blocks, 'type'))->toContain('callout')
        ->and(array_column($first->fresh()->blocks, 'type'))->not->toContain('callout')
        ->and(Storage::disk('local')->get($first->pdf_path))->toBe($firstBytes)
        ->and(hash('sha256', $firstBytes))->toBe($first->fresh()->pdf_sha256)
        ->and($document->fresh()->latestVersion()->version)->toBe(2)
        ->and($second->filename())->toBe('Proposition-DEV-2026-014-v2.pdf');
});

it('reopens the document from its page and leads to editing', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $document = proposalReadyDocument();
    app(FinalizeDocument::class)->handle($document);

    Livewire::test(ViewDocument::class, ['record' => $document->getRouteKey()])
        ->assertActionVisible('revise')
        ->callAction('revise')
        ->assertNotified('Nouvelle version en préparation');

    expect($document->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('does not offer to revise a draft', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $document = proposalReadyDocument();
    app(FinalizeDocument::class)->handle($document);
    app(ReviseDocument::class)->handle($document);

    Livewire::test(ViewDocument::class, ['record' => $document->getRouteKey()])->assertActionHidden('revise');
});

it('lists the versions of the document, most recent first, with their checksum', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $document = proposalReadyDocument();
    $first = app(FinalizeDocument::class)->handle($document);
    app(ReviseDocument::class)->handle($document);
    $second = app(FinalizeDocument::class)->handle($document->refresh());

    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $document->fresh(), 'pageClass' => ViewDocument::class])
        ->assertCanSeeTableRecords([$second, $first], inOrder: true)
        ->assertSee(substr($second->pdf_sha256, 0, 12))
        ->assertTableActionExists('download');
});
