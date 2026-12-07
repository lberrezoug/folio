<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Run every night by the scheduler: an issued, unpaid invoice whose
 * due date has passed becomes "overdue".
 */
class RefreshOverdueInvoices extends Command
{
    protected $signature = 'folio:refresh-overdue-invoices';

    protected $description = 'Mark issued invoices as overdue when they are due and not fully paid';

    public function handle(): int
    {
        $count = 0;

        // Pagination by identifier: the status, filtered here, changes during the traversal.
        Invoice::query()->becomingOverdue()->eachById(function (Invoice $invoice) use (&$count): void {
            DB::transaction(function () use ($invoice): void {
                Invoice::query()->lockForUpdate()->findOrFail($invoice->id)->refreshBalance();
            });
            $count++;
        });

        $this->info(__('console.refresh_overdue_invoices.overdue', ['count' => $count]));

        return self::SUCCESS;
    }
}
