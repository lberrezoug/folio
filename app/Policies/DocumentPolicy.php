<?php

namespace App\Policies;

use App\Enums\Area;
use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Only the owner accesses documents. A draft can be edited, deleted and
 * finalized; a finalized document can only be reopened for a new version.
 */
class DocumentPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Sales;
    }

    public function update(User $user, Model $model): bool
    {
        return parent::update($user, $model)
            && $model instanceof Document
            && $model->status === DocumentStatus::Draft;
    }

    public function delete(User $user, Model $model): bool
    {
        // A reopened draft keeps its finalized versions: it can no longer be deleted.
        return parent::delete($user, $model)
            && $model instanceof Document
            && $model->status === DocumentStatus::Draft
            && ! $model->versions()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function finalize(User $user, Document $document): bool
    {
        return $user->canWrite($this->area()) && $document->status === DocumentStatus::Draft;
    }

    public function revise(User $user, Document $document): bool
    {
        return $user->canWrite($this->area()) && $document->status === DocumentStatus::Finalized;
    }
}
