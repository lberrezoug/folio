<?php

use App\Documents\Blocks\PricingSnapshot;
use App\Enums\ServiceUnit;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;

function pricedQuote(): SalesDocument
{
    $quote = SalesDocument::factory()->create(['payment_terms' => 'Acompte de 30 % à la commande.']);
    SalesDocumentLine::factory()->create([
        'sales_document_id' => $quote->id, 'description' => 'Audit du parc', 'quantity' => '5', 'unit' => ServiceUnit::Day, 'unit_price' => '45000.00',
    ]);
    SalesDocumentLine::factory()->create([
        'sales_document_id' => $quote->id, 'description' => 'Licence de sauvegarde', 'quantity' => '1.5', 'unit' => ServiceUnit::Flat, 'unit_price' => '96000.00',
    ]);

    return $quote->refresh();
}

it('picks up the lines, total and total in words of the quote', function () {
    $snapshot = PricingSnapshot::fromQuote(pricedQuote());

    expect($snapshot->lines)->toHaveCount(2)
        ->and($snapshot->lines[0])->toBe([
            'description' => 'Audit du parc', 'quantity' => '5', 'unit' => 'jour',
            'unit_price' => "45\u{202F}000,00", 'total' => "225\u{202F}000,00",
        ])
        ->and($snapshot->lines[1]['quantity'])->toBe('1,5')
        ->and($snapshot->total)->toBe("369\u{202F}000,00 DA")
        ->and($snapshot->totalRaw)->toBe('369000.00')
        ->and($snapshot->totalInWords)->toContain('trois cent soixante-neuf mille')
        ->and($snapshot->paymentTerms)->toBe('Acompte de 30 % à la commande.');
});

it('rebuilds identically from an array', function () {
    $snapshot = PricingSnapshot::fromQuote(pricedQuote());

    expect(PricingSnapshot::fromArray($snapshot->toArray()))->toEqual($snapshot);
});

it('does not follow later changes to the quote', function () {
    $quote = pricedQuote();
    $snapshot = PricingSnapshot::fromQuote($quote);

    $quote->lines()->first()->update(['quantity' => '10']);

    expect($snapshot->total)->toBe("369\u{202F}000,00 DA")
        ->and(PricingSnapshot::fromQuote($quote->refresh())->total)->not->toBe($snapshot->total);
});

it('tolerates an incomplete or malformed array', function () {
    $snapshot = PricingSnapshot::fromArray(['lines' => ['x', ['description' => ['a']]], 'total' => 12]);

    expect($snapshot->lines)->toHaveCount(1)
        ->and($snapshot->lines[0]['description'])->toBe('')
        ->and($snapshot->total)->toBe('12')
        ->and($snapshot->number)->toBe('');
});
