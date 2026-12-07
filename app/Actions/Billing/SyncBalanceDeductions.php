<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\ServiceUnit;
use App\Exceptions\BillingException;
use App\Models\Invoice;
use App\Models\InvoiceLine;

/**
 * "Deposit deduction FAC-..." lines of a draft balance invoice: one per
 * deposit issued on the same quote, for its amount minus its credit notes.
 * Replayed at issue time, to account for a deposit issued in the meantime.
 */
final class SyncBalanceDeductions
{
    public function handle(Invoice $balance): void
    {
        if ($balance->type !== InvoiceType::Balance || $balance->quote_id === null) {
            return;
        }

        $deposits = Invoice::query()
            ->where('quote_id', $balance->quote_id)
            ->where('type', InvoiceType::Deposit->value)
            ->orderBy('id')
            ->get();

        if ($deposits->contains(fn (Invoice $deposit): bool => $deposit->status === InvoiceStatus::Draft)) {
            throw BillingException::draftDeposit((string) $balance->quote?->number);
        }

        $balance->lines()->whereNotNull('deducted_invoice_id')->get()->each(fn (InvoiceLine $line) => $line->delete());

        foreach ($deposits as $deposit) {
            $deducted = $deposit->total->minus($deposit->credited_total);

            if (! $deducted->isPositive()) {
                continue;
            }

            $line = new InvoiceLine([
                'description' => "Déduction acompte {$deposit->number}",
                'quantity' => '1',
                'unit' => ServiceUnit::Flat,
                'unit_price' => $deducted->negated(),
            ]);
            $line->deducted_invoice_id = $deposit->id;
            $balance->lines()->save($line);
        }
    }
}
