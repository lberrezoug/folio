<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Accounting record: a payment is recorded from its invoice (RecordPayment)
 * and can be neither edited nor deleted; it can be cancelled once, with a reason.
 */
class PaymentPolicy extends AccountingRecordPolicy
{
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $model): bool
    {
        return false;
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function cancel(User $user, Payment $payment): bool
    {
        return $user->canWrite($this->area()) && ! $payment->isCancelled();
    }
}
