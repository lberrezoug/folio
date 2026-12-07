<?php

namespace App\Actions\Dunning;

use App\Enums\DunningDraftStatus;
use App\Exceptions\DunningException;
use App\Models\DunningDraft;
use Illuminate\Support\Facades\DB;

final class DismissDunning
{
    public function handle(DunningDraft $draft): void
    {
        DB::transaction(function () use ($draft): void {
            $locked = DunningDraft::query()->lockForUpdate()->findOrFail($draft->id);

            if (! $locked->isPending()) {
                throw DunningException::alreadyHandled();
            }

            $locked->forceFill(['status' => DunningDraftStatus::Dismissed])->save();
        });
    }
}
