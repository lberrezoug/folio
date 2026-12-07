<?php

use App\Actions\Sales\AcceptQuote;
use App\Actions\Sales\CreateProformaFromQuote;
use App\Actions\Sales\IssueSalesDocument;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

function pipelineStageId(string $name): int
{
    return PipelineStage::query()->where('name', $name)->value('id');
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('computes line and document totals without floats', function () {
    $quote = SalesDocument::factory()->create();
    $quote->lines()->create(['description' => 'Conseil', 'quantity' => '1.5', 'unit' => 'day', 'unit_price' => '83300.33']);
    $quote->lines()->create(['description' => 'Diagnostic', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '250000']);

    expect((string) $quote->lines()->first()->total)->toBe('124950.50')
        ->and((string) $quote->fresh()->total)->toBe('374950.50');
});

it('recomputes the total when a line is deleted', function () {
    $quote = SalesDocument::factory()->hasLines(2, ['quantity' => '1', 'unit_price' => '1000'])->create();

    $quote->lines()->first()->delete();

    expect((string) $quote->fresh()->total)->toBe('1000.00');
});

it('does not number a draft', function () {
    expect(SalesDocument::factory()->create()->number)->toBeNull();
});

it('assigns the number, date and validity on issue', function () {
    $quote = SalesDocument::factory()->create(['validity_days' => 30]);
    $proforma = SalesDocument::factory()->proforma()->create();

    app(IssueSalesDocument::class)->handle($quote);
    app(IssueSalesDocument::class)->handle($proforma);

    expect($quote->number)->toBe('DEV-2026-001')
        ->and($quote->status)->toBe(SalesDocumentStatus::Sent)
        ->and($quote->issued_on->toDateString())->toBe('2026-06-15')
        ->and($quote->valid_until->toDateString())->toBe('2026-07-15')
        ->and($proforma->number)->toBe('PRO-2026-001');
});

it('refuses to issue the same document twice', function () {
    $quote = SalesDocument::factory()->create();
    app(IssueSalesDocument::class)->handle($quote);

    app(IssueSalesDocument::class)->handle($quote->fresh());
})->throws(LockedDocumentException::class);

it('advances the opportunity to "Proposition envoyée" when the quote is issued', function () {
    $opportunity = Opportunity::factory()->inStage('Contacté')->create();
    $quote = SalesDocument::factory()->for($opportunity)->create(['company_id' => $opportunity->company_id]);

    app(IssueSalesDocument::class)->handle($quote);

    expect($opportunity->fresh()->pipeline_stage_id)->toBe(pipelineStageId('Proposition envoyée'));
});

it('never moves an already signed opportunity backward', function () {
    $opportunity = Opportunity::factory()->inStage('En cours')->create();
    $quote = SalesDocument::factory()->for($opportunity)->create(['company_id' => $opportunity->company_id]);

    app(IssueSalesDocument::class)->handle($quote);

    expect($opportunity->fresh()->pipeline_stage_id)->toBe(pipelineStageId('En cours'));
});

it('accepts a sent quote and moves the opportunity to "Signé"', function () {
    $opportunity = Opportunity::factory()->inStage('Proposition envoyée')->create();
    $quote = SalesDocument::factory()->for($opportunity)->issued()->create(['company_id' => $opportunity->company_id]);

    app(AcceptQuote::class)->handle($quote, 'signed/'.Str::uuid().'.pdf');

    expect($quote->fresh()->status)->toBe(SalesDocumentStatus::Accepted)
        ->and($quote->fresh()->accepted_at)->not->toBeNull()
        ->and($quote->fresh()->signed_file_path)->toStartWith('signed/')
        ->and($opportunity->fresh()->pipeline_stage_id)->toBe(pipelineStageId('Signé'));
});

it('refuses to accept a draft or a proforma', function (string $state) {
    $document = SalesDocument::factory()->{$state}()->create();

    app(AcceptQuote::class)->handle($document, 'signed/x.pdf');
})->with(['brouillon' => 'draft', 'proforma' => 'proforma'])->throws(LockedDocumentException::class);

it('locks an accepted quote: no edit, no line change, no deletion', function (Closure $change) {
    $quote = SalesDocument::factory()->accepted()->hasLines(1)->create();

    $change($quote);
})->with([
    'subject' => [fn (SalesDocument $quote) => $quote->update(['subject' => 'Autre'])],
    'line updated' => [fn (SalesDocument $quote) => $quote->lines()->first()->update(['quantity' => '9'])],
    'line added' => [fn (SalesDocument $quote) => $quote->lines()->create(['description' => 'x', 'quantity' => '1', 'unit' => 'day', 'unit_price' => '1'])],
    'line deleted' => [fn (SalesDocument $quote) => $quote->lines()->first()->delete()],
    'deletion' => [fn (SalesDocument $quote) => $quote->delete()],
])->throws(LockedDocumentException::class);

it('forbids deleting a numbered document, not a draft', function () {
    $draft = SalesDocument::factory()->create();
    $draft->delete();

    expect(SalesDocument::query()->whereKey($draft->id)->exists())->toBeFalse();

    SalesDocument::factory()->issued()->create()->delete();
})->throws(LockedDocumentException::class);

it('creates the draft proforma of an accepted quote, lines included', function () {
    $quote = SalesDocument::factory()->accepted()
        ->hasLines(2, ['quantity' => '2', 'unit_price' => '50000'])
        ->create(['subject' => 'Audit du SI', 'payment_terms' => 'Virement à 30 jours']);

    $proforma = app(CreateProformaFromQuote::class)->handle($quote);

    expect($proforma->type)->toBe(SalesDocumentType::Proforma)
        ->and($proforma->status)->toBe(SalesDocumentStatus::Draft)
        ->and($proforma->number)->toBeNull()
        ->and($proforma->source_quote_id)->toBe($quote->id)
        ->and($proforma->company_id)->toBe($quote->company_id)
        ->and($proforma->subject)->toBe('Audit du SI')
        ->and($proforma->payment_terms)->toBe('Virement à 30 jours')
        ->and($proforma->lines)->toHaveCount(2)
        ->and((string) $proforma->total)->toBe('200000.00');
});

it('refuses to create a proforma from a non-accepted quote', function () {
    app(CreateProformaFromQuote::class)->handle(SalesDocument::factory()->issued()->create());
})->throws(LockedDocumentException::class);

it('only lets the owner edit a quote, and only until it is accepted', function () {
    $owner = User::factory()->create();
    $accountant = User::factory()->accountant()->create();
    $sent = SalesDocument::factory()->issued()->create();
    $accepted = SalesDocument::factory()->accepted()->create();

    expect($owner->can('update', $sent))->toBeTrue()
        ->and($owner->can('update', $accepted))->toBeFalse()
        ->and($accountant->can('update', $sent))->toBeFalse()
        ->and($owner->can('delete', $sent))->toBeFalse()
        ->and($owner->can('delete', SalesDocument::factory()->create()))->toBeTrue();
});

it('logs the document and its total, not each line', function () {
    $quote = SalesDocument::factory()->create();
    SalesDocumentLine::factory()->for($quote, 'document')->create(['quantity' => '1', 'unit_price' => '500']);

    $logged = Activity::query()->where('subject_type', $quote->getMorphClass())->where('subject_id', $quote->id)->latest('id')->first();

    expect($logged->attribute_changes->get('attributes'))->toBe(['total' => '500.00'])
        ->and(Activity::query()->where('subject_type', (new SalesDocumentLine)->getMorphClass())->exists())->toBeFalse();
});
