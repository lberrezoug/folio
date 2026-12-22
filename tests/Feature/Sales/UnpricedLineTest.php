<?php

use App\Actions\Documents\CreateDocument;
use App\Actions\Missions\CreateMission;
use App\Actions\Sales\IssueSalesDocument;
use App\Actions\Sales\SendSalesDocument;
use App\Enums\SalesDocumentStatus;
use App\Enums\ServiceUnit;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\Template;
use App\Pdf\SalesDocumentPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/** Draft quote with a line at 1,000.00 and a day line without a price. */
function unpricedQuote(?string $missing = null): SalesDocument
{
    $quote = SalesDocument::factory()->create();
    SalesDocumentLine::factory()->for($quote, 'document')->create(['unit' => ServiceUnit::Flat, 'unit_price' => '1000.00']);
    SalesDocumentLine::factory()->for($quote, 'document')->create(['quantity' => '3', 'unit_price' => $missing]);

    return $quote->refresh();
}

it('counts a line without a price as zero until it is completed', function () {
    $quote = unpricedQuote();
    $line = $quote->lines()->whereNull('unit_price')->first();

    expect($line->unit_price)->toBeNull()
        ->and((string) $line->total)->toBe('0.00')
        ->and((string) $quote->total)->toBe('1000.00');

    $line->update(['unit_price' => '500.00']);

    expect((string) $quote->fresh()->total)->toBe('2500.00');
});

it('refuses to issue a quote with a missing price, without using a number', function () {
    $quote = unpricedQuote();

    expect(fn () => app(IssueSalesDocument::class)->handle($quote))
        ->toThrow(LockedDocumentException::class, __('errors.locked.missing_price', ['label' => $quote->label()]));

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Draft)
        ->and($quote->fresh()->number)->toBeNull();

    $quote->lines()->whereNull('unit_price')->first()->update(['unit_price' => '500.00']);
    app(IssueSalesDocument::class)->handle($quote->refresh());

    expect($quote->fresh()->number)->toEndWith('-001');
});

it('still issues a line offered at zero', function () {
    $quote = unpricedQuote('0');

    app(IssueSalesDocument::class)->handle($quote);

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Sent);
});

it('refuses to send a quote with a missing price', function () {
    Mail::fake();
    $quote = unpricedQuote();

    expect(fn () => app(SendSalesDocument::class)->handle($quote, 'client@example.com', 'Quote', 'Hello'))
        ->toThrow(LockedDocumentException::class);

    Mail::assertNothingOutgoing();
    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Draft);
});

it('refuses a proposal while a price is missing', function () {
    expect(fn () => app(CreateDocument::class)->handle(unpricedQuote(), new Template))
        ->toThrow(DocumentException::class, __('errors.document.missing_price'));
});

it('leaves the daily rate of a mission empty when the day line has no price', function () {
    $quote = unpricedQuote();

    expect(app(CreateMission::class)->handle($quote->company, [], $quote)->daily_rate)->toBeNull();
});

it('shows the missing price on screen and in the PDF', function () {
    $this->actingAs(missionOwner());
    $quote = unpricedQuote();

    Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])->assertOk()->assertSee(__('sales.price_missing'));

    $rows = app(SalesDocumentPdf::class)->data($quote, null)['rows'];
    expect($rows[1]['unitPrice'])->toBe(__('client_documents.common.to_complete'))
        ->and($rows[1]['total'])->toBe('')
        ->and(app(SalesDocumentPdf::class)->render($quote))->toStartWith('%PDF');
});

it('notifies the refusal on the quote page and asks for the price on the form', function () {
    $this->actingAs(missionOwner());
    $quote = unpricedQuote();

    Livewire::test(ViewQuote::class, ['record' => $quote->getKey()])->callAction('issue')
        ->assertNotified(__('errors.locked.missing_price', ['label' => $quote->label()]));
    Livewire::test(EditQuote::class, ['record' => $quote->getKey()])->call('save')->assertHasFormErrors();

    expect(DB::table('sales_document_lines')->whereNull('unit_price')->count())->toBe(1);
});

it('saves the missing price from the form of a quote with several lines', function () {
    $this->actingAs(missionOwner());
    $quote = unpricedQuote();
    $page = Livewire::test(EditQuote::class, ['record' => $quote->getKey()]);
    $key = array_key_last($page->get('data.lines'));

    $page->set("data.lines.{$key}.unit_price", '500.00')->call('save')->assertHasNoFormErrors();

    expect((string) $quote->fresh()->total)->toBe('2500.00');
});
