<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateOwner extends Command
{
    protected $signature = 'folio:create-owner';

    protected $description = 'Create the owner account of Folio';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error(__('console.create_owner.exists'));

            return self::FAILURE;
        }

        $data = [
            'name' => (string) $this->ask(__('console.prompts.full_name')),
            'email' => (string) $this->ask(__('console.prompts.email')),
            'password' => (string) $this->secret(__('console.prompts.password')),
            'password_confirmation' => (string) $this->secret(__('console.prompts.password_confirmation')),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
        ]);

        $this->info(__('console.create_owner.created'));

        return self::SUCCESS;
    }
}
