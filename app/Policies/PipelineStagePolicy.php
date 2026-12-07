<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PipelineStagePolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Catalog;
    }

    /**
     * A stage carrying opportunities, even deleted ones, cannot be deleted.
     */
    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model)
            && $model instanceof PipelineStage
            && ! $model->opportunities()->exists();
    }

    /**
     * Bulk deletion disabled: the rule above is checked stage by stage.
     */
    public function deleteAny(User $user): bool
    {
        return false;
    }
}
