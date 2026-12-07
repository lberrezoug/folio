<?php

use App\Enums\NumberedDocument;
use App\Support\DocumentNumberer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('prepares the year\'s counter row without assigning a number', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $numberer = app(DocumentNumberer::class);

    $numberer->prepare(NumberedDocument::Invoice);
    $numberer->prepare(NumberedDocument::Invoice);

    $row = DB::table('document_counters')->where(['type' => 'invoice', 'year' => 2026]);

    expect($row->count())->toBe(1)
        ->and((int) $row->value('last_number'))->toBe(0)
        ->and($numberer->next(NumberedDocument::Invoice))->toBe('FAC-2026-001');
});
