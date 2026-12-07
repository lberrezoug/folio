<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Only a draft can be edited or deleted; an issued invoice is frozen
 * (the model guarantees it too) and is corrected by a credit note.
 */
class InvoicePolicy extends AccountingRecordPolicy
{
    public function update(User $user, Model $model): bool
    {
        return parent::update($user, $model)
            && $model instanceof Invoice
            && $model->status === InvoiceStatus::Draft;
    }

    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model)
            && $model instanceof Invoice
            && $model->status === InvoiceStatus::Draft
            && $model->number === null;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    /**
     * Presentation only: allowed even once the document is locked.
     */
    public function chooseLayout(User $user, Invoice $invoice): bool
    {
        return $user->canWrite($this->area());
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        return $user->canWrite($this->area()) && $invoice->status === InvoiceStatus::Draft;
    }

    public function recordPayment(User $user, Invoice $invoice): bool
    {
        return $user->canWrite($this->area()) && $invoice->status->isOpen();
    }

    public function issueCreditNote(User $user, Invoice $invoice): bool
    {
        return $user->canWrite($this->area()) && $invoice->status->isOpen();
    }
}
