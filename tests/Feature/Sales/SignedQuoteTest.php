<?php

use App\Enums\SalesDocumentStatus;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
});

it('accepts the quote when the signed scan is uploaded and moves the opportunity to "Signé"', function (string $file, string $mime, string $extension) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $opportunity = Opportunity::factory()->inStage('Proposition envoyée')->create();
    $quote = SalesDocument::factory()->issued()->for($opportunity)->create(['company_id' => $opportunity->company_id]);

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('accept', data: ['signed_file' => UploadedFile::fake()->create($file, 800, $mime)])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $quote->refresh();

    expect($quote->status)->toBe(SalesDocumentStatus::Accepted)
        ->and($quote->signed_file_path)->toMatch('#^signed-quotes/[0-9a-f-]{36}\.'.$extension.'$#')
        ->and($opportunity->fresh()->pipeline_stage_id)->toBe(PipelineStage::signed()->id);

    Storage::disk('local')->assertExists($quote->signed_file_path);
})->with([
    'pdf' => ['scan.pdf', 'application/pdf', 'pdf'],
    'png' => ['scan.png', 'image/png', 'png'],
    'jpg' => ['scan.jpg', 'image/jpeg', 'jpg'],
]);

it('refuses a file of another type or over 10 MB', function (UploadedFile $file) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->issued()->create();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('accept', data: ['signed_file' => $file])
        ->assertHasActionErrors(['signed_file']);

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Sent);
})->with([
    'html' => fn () => UploadedFile::fake()->create('scan.html', 10, 'text/html'),
    'trop lourd' => fn () => UploadedFile::fake()->create('scan.pdf', 10241, 'application/pdf'),
]);

it('still accepts an expired quote (late signature)', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->issued()->create();
    $quote->forceFill(['status' => SalesDocumentStatus::Expired])->save();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('accept', data: ['signed_file' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf')]);

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Accepted);
});

it('offers the upload neither on a draft nor on an already accepted quote', function () {
    $owner = User::factory()->withAppAuthentication()->create();

    $this->actingAs($owner);
    Livewire::test(ViewQuote::class, ['record' => SalesDocument::factory()->create()->id])->assertActionHidden('accept');
    Livewire::test(ViewQuote::class, ['record' => SalesDocument::factory()->accepted()->create()->id])->assertActionHidden('accept');
});

it('downloads the signed quote', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $quote = SalesDocument::factory()->accepted()->create(['number' => 'DEV-2026-009']);
    Storage::disk('local')->put($quote->signed_file_path, '%PDF-1.4 scan');

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('downloadSigned')
        ->assertFileDownloaded('DEV-2026-009-signe.pdf');
});
