<?php

use App\Enums\DocumentStatus;
use App\Exceptions\LockedDocumentException;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Database\QueryException;

it('lets a draft be edited and deleted', function () {
    $document = Document::factory()->create();

    $document->update(['title' => 'Nouveau titre', 'blocks' => [['type' => 'text', 'data' => ['body' => '<p>Autre</p>']]]]);
    $document->delete();

    expect(Document::find($document->id))->toBeNull();
});

dataset('frozen document fields', [
    'blocks' => [['blocks' => []]],
    'title' => [['title' => 'Autre']],
    'template' => [['template_version' => 9]],
]);

it('refuses to edit a finalised document', function (array $changes) {
    $document = Document::factory()->finalized()->create();

    expect(fn () => $document->forceFill($changes)->save())->toThrow(LockedDocumentException::class);
})->with('frozen document fields');

it('lets a finalised document be reopened as a draft', function () {
    $document = Document::factory()->finalized()->create();

    $document->forceFill(['status' => DocumentStatus::Draft])->save();

    expect($document->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('refuses to delete a document that has a version, even when reopened', function () {
    $document = Document::factory()->finalized()->create();
    $document->forceFill(['status' => DocumentStatus::Draft])->save();

    expect(fn () => $document->delete())->toThrow(LockedDocumentException::class);
});

dataset('frozen version fields', [
    'blocks' => [['blocks' => [['type' => 'text', 'data' => ['body' => '<p>Modifié</p>']]]]],
    'fingerprint' => [['pdf_sha256' => str_repeat('a', 64)]],
    'file' => [['pdf_path' => 'documents/autre.pdf']],
    'prices' => [['pricing' => ['total' => '1,00 DA']]],
    'date' => [['finalized_at' => '2027-01-01 00:00:00']],
]);

it('refuses to edit a version', function (array $changes) {
    $version = DocumentVersion::factory()->create();

    expect(fn () => $version->forceFill($changes)->save())->toThrow(LockedDocumentException::class);
})->with('frozen version fields');

it('lets the sending of a version be noted', function () {
    $version = DocumentVersion::factory()->create();

    $version->forceFill(['sent_at' => now(), 'sent_to' => 'client@example.dz'])->save();

    expect($version->fresh()->sent_to)->toBe('client@example.dz');
});

it('refuses to delete a version', function () {
    $version = DocumentVersion::factory()->create();

    expect(fn () => $version->delete())->toThrow(LockedDocumentException::class);
});

it('refuses two versions with the same number for a document', function () {
    $version = DocumentVersion::factory()->create();

    DocumentVersion::factory()->create(['document_id' => $version->document_id, 'version' => $version->version]);
})->throws(QueryException::class);

it('gives the latest version of the document', function () {
    $document = Document::factory()->finalized()->create();
    DocumentVersion::factory()->create(['document_id' => $document->id, 'version' => 2]);

    expect($document->latestVersion()?->version)->toBe(2)
        ->and($document->versions)->toHaveCount(2);
});

it('reserves documents to the owner, according to their status', function () {
    $accountant = User::factory()->accountant()->create();
    $owner = User::factory()->create();
    $draft = Document::factory()->create();
    $finalized = Document::factory()->finalized()->create();
    $version = $finalized->latestVersion();

    expect($accountant->can('viewAny', Document::class))->toBeFalse()
        ->and($accountant->can('view', $draft))->toBeFalse()
        ->and($accountant->can('view', $version))->toBeFalse()
        ->and($accountant->can('finalize', $draft))->toBeFalse()
        ->and($owner->can('view', $draft))->toBeTrue()
        ->and($owner->can('update', $draft))->toBeTrue()
        ->and($owner->can('update', $finalized))->toBeFalse()
        ->and($owner->can('delete', $draft))->toBeTrue()
        ->and($owner->can('delete', $finalized))->toBeFalse()
        ->and($owner->can('finalize', $draft))->toBeTrue()
        ->and($owner->can('finalize', $finalized))->toBeFalse()
        ->and($owner->can('revise', $finalized))->toBeTrue()
        ->and($owner->can('revise', $draft))->toBeFalse()
        ->and($owner->can('send', $version))->toBeTrue()
        ->and($owner->can('update', $version))->toBeFalse()
        ->and($owner->can('delete', $version))->toBeFalse();
});
