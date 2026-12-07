<?php

namespace App\Pdf;

use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Locales;
use App\Support\Money;
use App\Support\RevenueBook;

final class RevenueBookPdf
{
    use BuildsLetterhead;

    public function __construct(
        private readonly IdentitySettings $identity,
        private readonly RevenueBook $book,
    ) {}

    public function render(int $year, ?int $month): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($year, $month): string {
            $book = $this->book->forPeriod($year, $month);

            return app(DompdfRenderer::class)->render(view('pdf.revenue-book', $this->letterhead() + [
                'isDraft' => false,
                'period' => $month === null ? (string) $year : sprintf('%02d/%d', $month, $year),
                'rows' => array_map(fn (array $row): array => [
                    'date' => $row['date'],
                    'invoice' => $row['invoice'],
                    'client' => $row['client'],
                    'method' => $row['method'],
                    'amount' => Money::number($row['amount']),
                ], $book['rows']),
                'total' => Money::number($book['total']),
            ])->render());
        });
    }

    public function filename(int $year, ?int $month): string
    {
        return 'livre-des-recettes-'.$year.($month === null ? '' : sprintf('-%02d', $month)).'.pdf';
    }
}
