<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;

/**
 * Backfill for invoices issued before the client snapshot existed: freezes the client details
 * on them. The immutability observer rejects
 * any Eloquent save of an issued invoice: the column is therefore written by
 * the query builder, and only where it is empty (re-runnable command).
 */
class SnapshotIssuedInvoices extends Command
{
    protected $signature = 'folio:snapshot-issued-invoices';

    protected $description = 'Freeze the client details on issued invoices that have none yet';

    public function handle(): int
    {
        $count = 0;

        Invoice::query()
            ->whereNotNull('number')
            ->whereNull('client_snapshot')
            ->with(['company', 'contact'])
            ->eachById(function (Invoice $invoice) use (&$count): void {
                // Go through the cast to encrypt, without triggering the "updating" event.
                $encrypted = (new Invoice)
                    ->forceFill(['client_snapshot' => Invoice::clientSnapshotFor($invoice->company, $invoice->contact)])
                    ->getAttributes()['client_snapshot'];

                $count += Invoice::query()
                    ->whereKey($invoice->id)
                    ->whereNull('client_snapshot')
                    ->toBase()
                    ->update(['client_snapshot' => $encrypted]);
            });

        $this->info(__('console.snapshot_issued_invoices.completed', ['count' => $count]));

        return self::SUCCESS;
    }
}
