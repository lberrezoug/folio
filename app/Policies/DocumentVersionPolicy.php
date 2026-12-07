<?php

namespace App\Policies;

use App\Enums\Area;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A finalized version can be viewed and sent; it can be neither edited nor deleted.
 */
class DocumentVersionPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Sales;
    }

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

    public function send(User $user, DocumentVersion $version): bool
    {
        return $user->canWrite($this->area());
    }
}
