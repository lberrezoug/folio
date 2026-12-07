<?php

use App\Enums\NumberedDocument;
use App\Settings\DocumentSettings;
use App\Support\DocumentNumberer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->numberer = app(DocumentNumberer::class);
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('numbers quotes DEV-YYYY-NNN without gaps', function () {
    expect($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-001')
        ->and($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-002')
        ->and($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-003');
});

it('keeps a separate counter per document type', function () {
    $this->numberer->next(NumberedDocument::Quote);
    $this->numberer->next(NumberedDocument::Quote);

    expect($this->numberer->next(NumberedDocument::Proforma))->toBe('PRO-2026-001')
        ->and($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-003');
});

it('restarts at 001 on January 1st, Algiers time', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:59', 'Africa/Algiers'));
    $this->numberer->next(NumberedDocument::Quote);
    $this->numberer->next(NumberedDocument::Quote);

    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:01', 'Africa/Algiers'));

    expect($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2027-001');
});

it('leaves no gap when the calling transaction is rolled back', function () {
    $this->numberer->next(NumberedDocument::Quote);

    try {
        DB::transaction(function () {
            expect($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-002');

            throw new RuntimeException('émission annulée');
        });
    } catch (RuntimeException) {
    }

    expect($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-002');
});

it('uses the prefix from the settings', function () {
    $settings = app(DocumentSettings::class);
    $settings->quote_prefix = 'D';
    $settings->save();

    expect($this->numberer->next(NumberedDocument::Quote))->toBe('D-2026-001');
});

it('goes past 999 without truncating the number', function () {
    DB::table('document_counters')->insert([
        'type' => NumberedDocument::Quote->value, 'year' => 2026, 'last_number' => 999,
    ]);

    expect($this->numberer->next(NumberedDocument::Quote))->toBe('DEV-2026-1000');
});
