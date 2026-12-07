<?php

namespace App\Console\Commands;

use App\Enums\SalesDocumentStatus;
use App\Models\SalesDocument;
use Illuminate\Console\Command;

/**
 * Run every night by the scheduler: a sent quote or proforma
 * whose validity date has passed becomes "expired".
 */
class ExpireSalesDocuments extends Command
{
    protected $signature = 'folio:expire-sales-documents';

    protected $description = 'Mark quotes and proformas as expired once their validity has passed';

    public function handle(): int
    {
        $count = 0;

        // Pagination by identifier: the status, filtered here, changes during the traversal.
        SalesDocument::query()->overdue()->eachById(function (SalesDocument $document) use (&$count): void {
            $document->forceFill(['status' => SalesDocumentStatus::Expired])->save();
            $count++;
        });

        $this->info(__('console.expire_sales_documents.expired', ['count' => $count]));

        return self::SUCCESS;
    }
}
