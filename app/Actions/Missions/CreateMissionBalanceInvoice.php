<?php

namespace App\Actions\Missions;

use App\Actions\Billing\CreateBalanceInvoice;
use App\Enums\InvoiceType;
use App\Enums\SalesDocumentStatus;
use App\Exceptions\MissionException;
use App\Models\AcceptanceReport;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Balance invoice proposed when the acceptance report is signed: that of the mission's
 * accepted quote (CreateBalanceInvoice, deposits deducted), attached to the mission.
 */
final class CreateMissionBalanceInvoice
{
    public function __construct(private readonly CreateBalanceInvoice $balance) {}

    public function proposes(AcceptanceReport $report): bool
    {
        $quote = $report->mission->quote;

        return $report->allowsBalanceInvoice()
            && $quote !== null
            && $quote->status === SalesDocumentStatus::Accepted
            && ! Invoice::query()->where('quote_id', $quote->id)->where('type', InvoiceType::Balance->value)->exists();
    }

    public function handle(AcceptanceReport $report): Invoice
    {
        if (! $report->allowsBalanceInvoice()) {
            throw MissionException::balanceNotDue();
        }

        $mission = $report->mission;
        $quote = $mission->quote;

        if ($quote === null || $quote->status !== SalesDocumentStatus::Accepted) {
            throw MissionException::noAcceptedQuote();
        }

        return DB::transaction(function () use ($quote, $mission): Invoice {
            $invoice = $this->balance->handle($quote);
            $invoice->forceFill(['mission_id' => $mission->id])->save();

            return $invoice;
        });
    }
}
