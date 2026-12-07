<?php

use App\Actions\Billing\IssueInvoice;
use App\Actions\Contracts\IssueContract;
use App\Enums\PaymentMethod;
use App\Filament\Forms\Components\GuardedFileUpload;
use App\Filament\Pages\Settings\ManageDocuments;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Filament\Resources\Contracts\Pages\EditContract;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesDocument;
use App\Models\User;
use App\Settings\DocumentSettings;
use App\Settings\IdentitySettings;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Filament passes a string sent by the browser through unchanged, as "a path to an existing file".
 * Every upload field goes through PrivateDocumentUpload::guard(): a tampered path must neither be attached to
 * a record, nor served later, nor deleted by a failure handler.
 */

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
    Storage::disk('local')->put('exports/full-export.zip', 'every client of the owner');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

function tamperedPath(): array
{
    return ['tampered' => 'exports/full-export.zip'];
}

it('drops a tampered path from a required upload and keeps the file', function () {
    $quote = SalesDocument::factory()->issued()->create();

    Livewire::test(ViewQuote::class, ['record' => $quote->id])
        ->callAction('accept', data: ['signed_file' => tamperedPath()])
        ->assertHasActionErrors(['signed_file']);

    expect($quote->fresh()->signed_file_path)->toBeNull();
    Storage::disk('local')->assertExists('exports/full-export.zip');
});

it('refuses a tampered path on an optional upload and never attaches or deletes it', function () {
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Advice', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);
    app(IssueInvoice::class)->handle($invoice);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('recordPayment', data: [
            'paid_on' => today()->toDateString(),
            'amount' => '400',
            'method' => PaymentMethod::Transfer->value,
            'attachment' => tamperedPath(),
        ])
        ->assertHasActionErrors(['attachment']);

    expect(Payment::query()->count())->toBe(0);
    Storage::disk('local')->assertExists('exports/full-export.zip');
});

it('refuses a tampered path on the signed contract upload and keeps the file', function () {
    $contract = Contract::factory()->create();
    app(IssueContract::class)->handle($contract);

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('uploadSigned', data: ['signed_file' => tamperedPath(), 'signed_on' => '2026-06-14'])
        ->assertHasActionErrors(['signed_file']);

    Storage::disk('local')->assertExists('exports/full-export.zip');
    expect($contract->fresh()->signed_file_path)->toBeNull();
});

it('refuses a tampered path on a payment whose amount is also refused', function () {
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Advice', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);
    app(IssueInvoice::class)->handle($invoice);

    Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('recordPayment', data: [
            'paid_on' => today()->toDateString(), 'amount' => '5000', 'method' => PaymentMethod::Transfer->value,
            'attachment' => tamperedPath(),
        ])
        ->assertHasActionErrors(['attachment']);

    Storage::disk('local')->assertExists('exports/full-export.zip');
});

it('still deletes the file it has just stored when the payment is refused', function () {
    $invoice = Invoice::factory()->create();
    $invoice->lines()->create(['description' => 'Advice', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '1000']);
    app(IssueInvoice::class)->handle($invoice);
    $before = Storage::disk('local')->allFiles();

    // More than the invoice: the domain action refuses it after the form stored the proof.
    expect(fn () => Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
        ->callAction('recordPayment', data: [
            'paid_on' => today()->toDateString(), 'amount' => '5000', 'method' => PaymentMethod::Transfer->value,
            'attachment' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
        ]))->not->toThrow(TypeError::class);

    expect(Storage::disk('local')->allFiles())->toEqualCanonicalizing($before)
        ->and(Payment::query()->count())->toBe(0);
});

it('keeps the file already saved on a record form, and refuses another one', function () {
    $contract = Contract::factory()->create();
    Storage::disk('local')->put((string) $contract->file_path, 'draft');

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->fillForm(['title' => 'Edited'])
        ->call('save')
        ->assertHasNoFormErrors();

    $saved = $contract->fresh();
    expect($saved->title)->toBe('Edited')
        ->and($saved->file_path)->toBe($contract->file_path);

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->set('data.file_path', tamperedPath())
        ->call('save');

    expect($contract->fresh()->file_path)->not->toBe('exports/full-export.zip');
});

it('refuses a tampered terms file in the settings', function () {
    Livewire::test(ManageDocuments::class)
        ->set('data.terms_file_path', tamperedPath())
        ->call('save');

    expect(app(DocumentSettings::class)->terms_file_path)->not->toBe('exports/full-export.zip');
});

it('keeps the saved terms file when the settings are saved without touching it', function () {
    Storage::disk('local')->put('terms/11111111-2222-3333-4444-555555555555.pdf', 'terms');
    $settings = app(DocumentSettings::class);
    $settings->terms_file_path = 'terms/11111111-2222-3333-4444-555555555555.pdf';
    $settings->save();

    Livewire::test(ManageDocuments::class)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(DocumentSettings::class)->terms_file_path)->toBe('terms/11111111-2222-3333-4444-555555555555.pdf');
});

it('refuses a tampered logo path and never deletes a file through the replaced-logo cleanup', function () {
    Livewire::test(ManageIdentity::class)
        ->set('data.logo_path', tamperedPath())
        ->call('save');

    expect(app(IdentitySettings::class)->logo_path)->not->toBe('exports/full-export.zip');
    Storage::disk('local')->assertExists('exports/full-export.zip');
});

it('never gives a preview or a signed URL for a path sent by the browser', function () {
    $component = Livewire::test(ManageIdentity::class)
        ->set('data.logo_path', tamperedPath());

    $field = collect($component->instance()->getSchema('form')->getFlatComponents(withHidden: true))
        ->first(fn ($candidate) => $candidate instanceof GuardedFileUpload && $candidate->getName() === 'logo_path');

    expect($field)->not->toBeNull()
        ->and($field->getUploadedFiles())->each->toBeNull();
});

it('still previews the file already saved on a record', function () {
    Storage::disk('local')->put('branding/11111111-2222-3333-4444-555555555555.png', 'png');
    $settings = app(IdentitySettings::class);
    $settings->logo_path = 'branding/11111111-2222-3333-4444-555555555555.png';
    $settings->save();

    $component = Livewire::test(ManageIdentity::class);
    $field = collect($component->instance()->getSchema('form')->getFlatComponents(withHidden: true))
        ->first(fn ($candidate) => $candidate instanceof GuardedFileUpload && $candidate->getName() === 'logo_path');

    expect(array_values($field->getUploadedFiles())[0])->toBeArray()->toHaveKey('name');
});
