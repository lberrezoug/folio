<?php

namespace App\Policies;

use App\Models\CreditNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Accounting record: a credit note is issued from its invoice (IssueCreditNote), then
 * can be neither edited nor deleted. Only its layout can still be chosen.
 */
class CreditNotePolicy extends AccountingRecordPolicy
{
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $model): bool
    {
        return false;
    }

    /**
     * Presentation only: allowed even once the document is locked.
     */
    public function chooseLayout(User $user, CreditNote $creditNote): bool
    {
        return $user->canWrite($this->area());
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
