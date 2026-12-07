<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

function createOwner(TestCase $test, string $email = 'Karim@Example.dz', string $password = 'Mot-de-passe-2026', ?string $confirmation = null): PendingCommand
{
    /** @var PendingCommand $command */
    $command = $test->artisan('folio:create-owner');

    return $command
        ->expectsQuestion('Nom complet', 'Karim Benali')
        ->expectsQuestion('Adresse e-mail', $email)
        ->expectsQuestion('Mot de passe (12 caractères minimum)', $password)
        ->expectsQuestion('Confirmez le mot de passe', $confirmation ?? $password);
}

it('creates the owner account', function () {
    createOwner($this)
        ->expectsOutputToContain('Compte créé')
        ->assertSuccessful();

    $user = User::query()->sole();

    expect($user->email)->toBe('karim@example.dz')
        ->and(Hash::check('Mot-de-passe-2026', $user->password))->toBeTrue()
        ->and($user->getAppAuthenticationSecret())->toBeNull();
});

it('refuses a second account', function () {
    User::factory()->create();

    $this->artisan('folio:create-owner')
        ->expectsOutputToContain('Un compte existe déjà')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('refuses a password that is too weak', function () {
    createOwner($this, password: 'court')->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('refuses a mismatched confirmation', function () {
    createOwner($this, confirmation: 'Autre-mot-de-passe-2026')->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('refuses an invalid e-mail address', function () {
    createOwner($this, email: 'pas-une-adresse')->assertFailed();

    expect(User::query()->count())->toBe(0);
});
