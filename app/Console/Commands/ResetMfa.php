<?php

namespace App\Console\Commands;

use App\Actions\Users\ResetMfa as ResetMfaAction;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Emergency way back in: an account that lost its authenticator app and its mailbox. Works for owners too, which
 * is why it lives on the server console and not in the interface.
 */
class ResetMfa extends Command
{
    protected $signature = 'folio:reset-mfa {email : E-mail address of the account}';

    protected $description = 'Reset the two-factor authentication of an account (sessions closed, set up again at next sign-in)';

    public function handle(ResetMfaAction $reset): int
    {
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error(__('console.reset_mfa.none'));

            return self::FAILURE;
        }

        if (! $this->confirm(__('console.reset_mfa.confirm', ['email' => $user->email]))) {
            return self::FAILURE;
        }

        $reset->handle($user, null);

        $this->info(__('console.reset_mfa.done', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
