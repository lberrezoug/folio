<?php

namespace App\Policies;

use App\Enums\Area;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Only a draft can be edited or deleted; an issued contract is frozen (the
 * model guarantees it too) and only allows signature and cancellation.
 */
class ContractPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Sales;
    }

    public function update(User $user, Model $model): bool
    {
        return parent::update($user, $model)
            && $model instanceof Contract
            && $model->status === ContractStatus::Draft;
    }

    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model)
            && $model instanceof Contract
            && $model->status === ContractStatus::Draft
            && $model->number === null;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function issue(User $user, Contract $contract): bool
    {
        return $user->canWrite($this->area()) && $contract->status === ContractStatus::Draft;
    }

    public function uploadSigned(User $user, Contract $contract): bool
    {
        return $user->canWrite($this->area()) && $contract->status === ContractStatus::Issued;
    }

    public function cancel(User $user, Contract $contract): bool
    {
        return $user->canWrite($this->area()) && $contract->status === ContractStatus::Issued;
    }
}
