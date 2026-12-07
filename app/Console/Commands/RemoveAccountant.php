<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Removes the access of one accountant, designated by e-mail address: the account is deleted and its sessions closed
 * immediately. Refused when the accountant has history (invoicing right or logged actions): deactivate them instead.
 */
class RemoveAccountant extends Command
{
    protected $signature = 'folio:remove-accountant {email : E-mail address of the accountant}';

    protected $description = 'Remove the accountant\'s access and close their sessions';

    public function handle(): int
    {
        $accountant = User::query()
            ->where('role', Role::Accountant->value)
            ->where('email', mb_strtolower(trim((string) $this->argument('email'))))
            ->first();

        if ($accountant === null) {
            $this->error(__('console.remove_accountant.none'));

            return self::FAILURE;
        }

        // An accountant who invoiced, or whose actions are in the activity log, is kept for the history:
        // deactivate the account from Settings, Users instead.
        $hasTrace = $accountant->can_invoice || Activity::query()
            ->where('causer_type', $accountant->getMorphClass())->where('causer_id', $accountant->id)->exists();

        if ($hasTrace) {
            $this->error(__('console.remove_accountant.has_history'));

            return self::FAILURE;
        }

        if (! $this->confirm(__('console.remove_accountant.confirm', ['email' => $accountant->email]))) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($accountant): void {
            DB::table('sessions')->where('user_id', $accountant->id)->delete();
            $accountant->delete();
        });

        activity('security')
            ->event('deleted')
            ->withProperties(['role' => Role::Accountant->value, 'utilisateur' => $accountant->email])
            ->log('Accès du comptable retiré');

        $this->info(__('console.remove_accountant.removed'));

        return self::SUCCESS;
    }
}
