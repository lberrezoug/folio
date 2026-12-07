<?php

use App\Support\RevenueBookCsv;
use Brick\Math\BigDecimal;

it('neutralizes a formula preceded by spaces or a tab', function () {
    $csv = (new RevenueBookCsv)->render([
        'rows' => [[
            'date' => '01/06/2026', 'invoice' => 'FAC-2026-001', 'client' => '  =1+1',
            'method' => 'virement', 'reference' => "\t@cmd", 'amount' => BigDecimal::of('100'),
        ]],
        'total' => BigDecimal::of('100'),
    ]);

    expect($csv)->toContain("'  =1+1")->and($csv)->toContain("'\t@cmd")
        ->and($csv)->not->toContain('"  =1+1');
});

it('leaves ordinary text intact', function () {
    $csv = (new RevenueBookCsv)->render([
        'rows' => [[
            'date' => '01/06/2026', 'invoice' => 'FAC-2026-001', 'client' => 'Société Alpha',
            'method' => 'virement', 'reference' => 'REF-1', 'amount' => BigDecimal::of('100'),
        ]],
        'total' => BigDecimal::of('100'),
    ]);

    expect($csv)->toContain('Société Alpha')->and($csv)->not->toContain("'Société");
});
