<?php

use App\Actions\Documents\FinalizeDocument;
use App\Enums\LayoutDocumentType;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\CreditNotesRelationManager;
use App\Filament\Resources\Proformas\Pages\ViewProforma;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Mail\DocumentMail;
use App\Mail\SalesDocumentMail;
use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\User;
use App\Pdf\InvoicePdf;
use App\Pdf\SalesDocumentPdf;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

/**
 * A record of each kind that can carry a layout, with the default type it follows.
 */
function choiceRecord(string $kind): Model
{
    return match ($kind) {
        'quote' => SalesDocument::factory()->create(),
        'proforma' => SalesDocument::factory()->create(['type' => SalesDocumentType::Proforma]),
        'invoice' => Invoice::factory()->issued()->create(['total' => '1000.00']),
        'credit_note' => CreditNote::factory()->create(),
    };
}

function choiceHtml(Model $record, ?DocumentLayout $layout = null): string
{
    return match (true) {
        $record instanceof SalesDocument => app(SalesDocumentPdf::class)->html($record, $layout),
        $record instanceof Invoice => app(InvoicePdf::class)->html($record, $layout),
        $record instanceof CreditNote => app(InvoicePdf::class)->creditNoteHtml($record, $layout),
    };
}

function choiceLayout(string $footer): DocumentLayout
{
    return DocumentLayout::factory()->create(['name' => $footer, 'options' => ['footer' => $footer]]);
}

function choiceSelect(Model $record, ?DocumentLayout $layout): Model
{
    $record->forceFill(['document_layout_id' => $layout?->id])->save();

    return $record->fresh();
}

/**
 * Footers printed by the PDF views while the attachments of an e-mail are built.
 *
 * @return list<string|null>
 */
function choiceAttachedFooters(DocumentMail|SalesDocumentMail $mail): array
{
    $footers = [];
    View::composer('pdf.sales-document', function ($view) use (&$footers): void {
        $footers[] = $view->getData()['footer'];
    });

    foreach ($mail->attachments() as $attachment) {
        $attachment->attachWith(fn () => null, fn (Closure $data) => $data());
    }

    return $footers;
}

dataset('choice kinds', ['quote', 'proforma', 'invoice', 'credit_note']);

it('prints the chosen layout, else the default of the type', function (string $kind) {
    $default = choiceLayout('Default footer');
    $default->makeDefaultFor(LayoutDocumentType::from($kind));
    $chosen = choiceLayout('Chosen footer');
    $record = choiceRecord($kind);

    expect(choiceHtml($record))->toContain('Default footer');

    $record = choiceSelect($record, $chosen);

    expect(choiceHtml($record))->toContain('Chosen footer')->not->toContain('Default footer')
        // A layout passed explicitly (preview) wins over the choice.
        ->and(choiceHtml($record, $default))->toContain('Default footer');
})->with('choice kinds');

it('goes back to the default when the chosen layout is deleted', function (string $kind) {
    choiceLayout('Default footer')->makeDefaultFor(LayoutDocumentType::from($kind));
    $chosen = choiceLayout('Chosen footer');
    $record = choiceSelect(choiceRecord($kind), $chosen);

    $chosen->delete();
    $record = $record->fresh();

    expect($record->document_layout_id)->toBeNull()
        ->and(choiceHtml($record))->toContain('Default footer');
})->with('choice kinds');

it('leaves a new record without a choice', function (string $kind) {
    expect(choiceRecord($kind)->document_layout_id)->toBeNull();
})->with('choice kinds');

it('logs the choice', function (string $kind) {
    $layout = choiceLayout('Chosen footer');
    $record = choiceRecord($kind);

    choiceSelect($record, $layout);

    $activity = Activity::query()->where('subject_type', $record->getMorphClass())
        ->where('subject_id', $record->getKey())->where('event', 'updated')->latest('id')->first();

    expect($activity?->attribute_changes?->get('attributes'))->toBe(['document_layout_id' => $layout->id]);
})->with('choice kinds');

it('attaches the chosen layout to the e-mail of a quote or proforma', function (string $kind) {
    $record = choiceSelect(choiceRecord($kind), choiceLayout('Chosen footer'));

    expect(choiceAttachedFooters(new SalesDocumentMail($record, 'Subject', 'Body')))->toBe(['Chosen footer']);
})->with(['quote', 'proforma']);

it('attaches the chosen layout to the quote sent with a proposal', function () {
    Storage::fake('local');
    $this->artisan('folio:templates:import')->assertSuccessful();
    $quote = proposalIssuedQuote();
    $version = app(FinalizeDocument::class)->handle(proposalReadyDocument(quote: $quote));
    choiceSelect($quote->fresh(), choiceLayout('Chosen footer'));

    expect(choiceAttachedFooters(new DocumentMail($version->fresh(), 'Subject', 'Body')))->toBe(['Chosen footer']);
});

it('changes the layout of a locked quote and nothing else', function (SalesDocumentStatus $status) {
    $layout = choiceLayout('Chosen footer');
    $quote = proposalIssuedQuote();
    $quote->forceFill(['status' => $status])->save();

    $quote = choiceSelect($quote->fresh(), $layout);

    expect($quote->document_layout_id)->toBe($layout->id)
        ->and(fn () => $quote->fresh()->forceFill(['subject' => 'Other'])->save())->toThrow(LockedDocumentException::class)
        ->and(fn () => $quote->fresh()->forceFill(['subject' => 'Other', 'document_layout_id' => null])->save())
        ->toThrow(LockedDocumentException::class)
        ->and(function () use ($quote): void {
            $this->travel(1)->minutes();
            $quote->fresh()->touch();
        })->toThrow(LockedDocumentException::class);
})->with([SalesDocumentStatus::Accepted, SalesDocumentStatus::Refused, SalesDocumentStatus::Expired]);

it('changes the layout of an issued invoice and nothing else', function () {
    $layout = choiceLayout('Chosen footer');
    $invoice = choiceSelect(choiceRecord('invoice'), $layout);

    expect($invoice->document_layout_id)->toBe($layout->id)
        ->and(fn () => $invoice->fresh()->forceFill(['subject' => 'Other'])->save())->toThrow(LockedDocumentException::class)
        ->and(fn () => $invoice->fresh()->forceFill(['total' => '1.00', 'document_layout_id' => null])->save())
        ->toThrow(LockedDocumentException::class)
        ->and(fn () => $invoice->fresh()->delete())->toThrow(LockedDocumentException::class)
        ->and($invoice->fresh()->document_layout_id)->toBe($layout->id);
});

it('changes the layout of a credit note and nothing else', function () {
    $layout = choiceLayout('Chosen footer');
    $creditNote = choiceSelect(choiceRecord('credit_note'), $layout);

    expect($creditNote->document_layout_id)->toBe($layout->id)
        ->and(fn () => $creditNote->fresh()->forceFill(['reason' => 'Other'])->save())->toThrow(LockedDocumentException::class)
        ->and(fn () => $creditNote->fresh()->forceFill(['amount' => '1.00', 'document_layout_id' => null])->save())
        ->toThrow(LockedDocumentException::class)
        ->and(fn () => $creditNote->fresh()->delete())->toThrow(LockedDocumentException::class);
});

it('chooses a layout from the document page and goes back to the default', function (string $kind, string $page) {
    $layout = choiceLayout('Chosen footer');
    $record = choiceRecord($kind);
    $component = Livewire::test($page, ['record' => $record->getKey()]);

    $component->callAction('chooseLayout', ['document_layout_id' => $layout->id])->assertHasNoFormErrors()->assertNotified();
    expect($record->fresh()->document_layout_id)->toBe($layout->id);

    $component->callAction('chooseLayout', ['document_layout_id' => null])->assertHasNoFormErrors();
    expect($record->fresh()->document_layout_id)->toBeNull();
})->with([
    ['quote', ViewQuote::class],
    ['quote', EditQuote::class],
    ['proforma', ViewProforma::class],
    ['invoice', ViewInvoice::class],
]);

it('chooses a layout for a credit note from its invoice', function () {
    $layout = choiceLayout('Chosen footer');
    $creditNote = CreditNote::factory()->create();

    Livewire::test(CreditNotesRelationManager::class, ['ownerRecord' => $creditNote->invoice, 'pageClass' => ViewInvoice::class])
        ->callAction(TestAction::make('chooseLayout')->table($creditNote), data: ['document_layout_id' => $layout->id])
        ->assertHasNoFormErrors();

    expect($creditNote->fresh()->document_layout_id)->toBe($layout->id);
});

it('refuses an unknown layout', function () {
    choiceLayout('Chosen footer');
    $invoice = choiceRecord('invoice');

    Livewire::test(ViewInvoice::class, ['record' => $invoice->getKey()])
        ->callAction('chooseLayout', ['document_layout_id' => 999999])
        ->assertHasFormErrors(['document_layout_id']);

    expect($invoice->fresh()->document_layout_id)->toBeNull();
});

it('hides the choice while no layout is saved', function () {
    Livewire::test(ViewInvoice::class, ['record' => choiceRecord('invoice')->getKey()])
        ->assertActionHidden('chooseLayout');
});

it('hides the choice from the accountant', function () {
    choiceLayout('Chosen footer');
    $creditNote = CreditNote::factory()->create();
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    Livewire::test(ViewInvoice::class, ['record' => $creditNote->invoice_id])->assertActionHidden('chooseLayout');
    Livewire::test(CreditNotesRelationManager::class, ['ownerRecord' => $creditNote->invoice, 'pageClass' => ViewInvoice::class])
        ->assertActionHidden(TestAction::make('chooseLayout')->table($creditNote));

    expect(auth()->user()->can('chooseLayout', $creditNote))->toBeFalse()
        ->and(auth()->user()->can('chooseLayout', $creditNote->invoice))->toBeFalse();
});
