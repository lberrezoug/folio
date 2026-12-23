<?php

namespace App\Support\Api;

use App\Enums\ApiSharing;
use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\User;
use App\Settings\ApiSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Share every company": the companies on Automatic are shared before they become clients. The
 * programs learn of the change like any other: records listed again, or withdrawn.
 */
final class ApiShareAll
{
    public function __construct(private readonly ApiSettings $settings) {}

    public function set(bool $shareAll, User $by): void
    {
        DB::transaction(function () use ($shareAll, $by): void {
            $this->settings->refresh();

            if ($this->settings->share_all === $shareAll) {
                return;
            }

            $this->settings->share_all = $shareAll;
            $this->settings->save();

            // Only these change side: the others are clients, or follow their own choice.
            Company::query()->where('api_sharing', ApiSharing::Auto->value)->whereNull('client_since')
                ->eachById(function (Company $company) use ($shareAll): void {
                    if ($shareAll) {
                        // Not a change of the company: neither its date nor the activity log.
                        Company::query()->whereKey($company->id)->toBase()->update(['api_shared_at' => CarbonImmutable::now()]);
                        ApiRemoval::forget('company', $company->public_id);
                        $company->forgetRemovalsOfRecords();
                    } else {
                        ApiRemoval::record('company', $company->public_id, ApiRemoval::WITHDRAWN);
                    }
                });

            activity('security')->causedBy($by)->event($shareAll ? 'api shares all' : 'api shares clients')
                ->log($shareAll ? 'API : toutes les sociétés partagées' : 'API : clients seulement partagés');
        });
    }
}
