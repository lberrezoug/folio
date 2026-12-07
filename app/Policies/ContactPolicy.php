<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * An anonymized contact remains visible (history, accounting records) but can
 * no longer be edited: nothing must reintroduce personal data.
 */
class ContactPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Crm;
    }

    public function update(User $user, Model $model): bool
    {
        return parent::update($user, $model)
            && ! ($model instanceof Contact && $model->isAnonymized());
    }
}
