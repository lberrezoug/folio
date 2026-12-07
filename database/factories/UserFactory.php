<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
            'role' => Role::Owner,
            'locale' => null,
            'disabled_at' => null,
        ];
    }

    /**
     * Disabled account: kept for history, with no access.
     */
    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'disabled_at' => now(),
        ]);
    }

    /**
     * Accountant: read-only access.
     */
    public function accountant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Accountant,
        ]);
    }

    public function withEmailAuthentication(): static
    {
        return $this->state(fn (array $attributes) => ['has_email_authentication' => true]);
    }

    public function readOnlyAdmin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::ReadOnlyAdmin]);
    }

    public function sales(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Sales]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * User who has set up two-factor authentication via an app.
     */
    public function withAppAuthentication(): static
    {
        return $this->state(fn (array $attributes) => [
            'app_authentication_secret' => AppAuthentication::make()->generateSecret(),
        ]);
    }
}
