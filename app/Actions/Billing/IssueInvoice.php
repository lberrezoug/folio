<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\NumberedDocument;
use App\Exceptions\BillingException;
use App\Exceptions\LockedDocumentException;
use App\Models\Invoice;
use App\Models\PipelineStage;
use App\Support\DocumentNumberer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issuing a draft: FAC- number, date, due date (on receipt for a
 * deposit), status "issued". Every line needs a price. A balance invoice first recalculates its
 * deposit deductions. The invoice is then frozen; the linked opportunity
 * advances to the "invoiced" stage.
 */
final class IssueInvoice
{
    public function __construct(
        private readonly DocumentNumberer $numberer,
        private readonly SyncBalanceDeductions $deductions,
    ) {}

    public function handle(Invoice $invoice): void
    {
        // Counter row created outside the transaction: see DocumentNumberer::prepare().
        $this->numberer->prepare(NumberedDocument::Invoice);

        DB::transaction(function () use ($invoice): void {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($current->status !== InvoiceStatus::Draft) {
                throw LockedDocumentException::invalidTransition($current->label(), __('actions.states.draft'));
            }

            if ($current->hasMissingPrice()) {
                throw LockedDocumentException::missingPrice($current->label());
            }

            $this->deductions->handle($current);
            $current->refresh();

            if (! $current->total->isPositive()) {
                throw BillingException::emptyInvoice($current->label());
            }

            $today = CarbonImmutable::today();

            $current->forceFill([
                'number' => $this->numberer->next(NumberedDocument::Invoice),
                'status' => InvoiceStatus::Issued,
                'locale' => $current->documentLocale(),
                'issued_on' => $today,
                'due_on' => $current->type === InvoiceType::Deposit ? $today : $today->addDays($current->payment_term_days),
                'client_snapshot' => Invoice::clientSnapshotFor($current->company, $current->contact),
            ])->save();

            $current->opportunity?->advanceTo(PipelineStage::invoiced());

            $invoice->setRawAttributes($current->getAttributes(), sync: true);
        }, DocumentNumberer::TRANSACTION_ATTEMPTS);
    }
}
