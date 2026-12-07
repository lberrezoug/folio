<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates an accountant account (read-only on billing; there can be several). Like the
 * owner, they set up two-factor authentication on first login.
 */
class CreateAccountant extends Command
{
    protected $signature = 'folio:create-accountant';

    protected $description = 'Create the accountant account (read-only on invoices, payments and exports)';

    public function handle(): int
    {
        if (! User::query()->where('role', Role::Owner->value)->exists()) {
            $this->error(__('console.create_accountant.owner_first'));

            return self::FAILURE;
        }

        $data = [
            'name' => (string) $this->ask(__('console.prompts.full_name')),
            'email' => mb_strtolower((string) $this->ask(__('console.prompts.email'))),
            'password' => (string) $this->secret(__('console.prompts.password')),
            'password_confirmation' => (string) $this->secret(__('console.prompts.password_confirmation')),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $accountant = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $accountant->role = Role::Accountant;
        $accountant->save();

        $this->info(__('console.create_accountant.created'));

        return self::SUCCESS;
    }
}
