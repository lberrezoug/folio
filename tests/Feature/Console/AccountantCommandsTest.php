<?php

use App\Enums\Role;
use App\Mail\SecurityAlertMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

function accountantCommandCreate(TestCase $test, string $email = 'Compta@Cabinet.dz', string $password = 'Comptable-2026-ok', ?string $confirmation = null): PendingCommand
{
    /** @var PendingCommand $command */
    $command = $test->artisan('folio:create-accountant');

    return $command
        ->expectsQuestion('Nom complet', 'Cabinet Comptable')
        ->expectsQuestion('Adresse e-mail', $email)
        ->expectsQuestion('Mot de passe (12 caractères minimum)', $password)
        ->expectsQuestion('Confirmez le mot de passe', $confirmation ?? $password);
}

it('creates the accountant account', function () {
    User::factory()->create();

    accountantCommandCreate($this)
        ->expectsOutputToContain('Compte comptable créé')
        ->assertSuccessful();

    $accountant = User::query()->where('role', Role::Accountant->value)->sole();

    expect($accountant->email)->toBe('compta@cabinet.dz')
        ->and($accountant->role)->toBe(Role::Accountant)
        ->and(Hash::check('Comptable-2026-ok', $accountant->password))->toBeTrue();
});

it('refuses to create the accountant before the owner', function () {
    $this->artisan('folio:create-accountant')
        ->expectsOutputToContain('Créez d\'abord le compte du propriétaire')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('creates a second accountant', function () {
    User::factory()->create();
    User::factory()->accountant()->create(['email' => 'first@cabinet.dz']);

    accountantCommandCreate($this, 'second@cabinet.dz')->assertSuccessful();

    expect(User::query()->where('role', Role::Accountant->value)->count())->toBe(2);
});

it('refuses an address already in use', function () {
    User::factory()->create(['email' => 'compta@cabinet.dz']);

    accountantCommandCreate($this)->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('refuses a password that is too weak for the accountant', function () {
    User::factory()->create();

    accountantCommandCreate($this, password: 'court')->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('removes the accountant and closes their sessions', function () {
    $owner = User::factory()->create();
    $accountant = User::factory()->accountant()->create();
    DB::table('sessions')->insert([
        ['id' => 'session-comptable', 'user_id' => $accountant->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ['id' => 'session-proprietaire', 'user_id' => $owner->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->getTimestamp()],
    ]);

    $this->artisan('folio:remove-accountant', ['email' => $accountant->email])
        ->expectsConfirmation("Retirer l'accès de {$accountant->email} ?", 'yes')
        ->expectsOutputToContain('Accès du comptable retiré')
        ->assertSuccessful();

    expect(User::query()->whereKey($accountant->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($owner->id)->exists())->toBeTrue()
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['session-proprietaire']);
});

it('removes nothing without confirmation', function () {
    User::factory()->create();
    $accountant = User::factory()->accountant()->create();

    $this->artisan('folio:remove-accountant', ['email' => $accountant->email])
        ->expectsConfirmation("Retirer l'accès de {$accountant->email} ?", 'no')
        ->assertFailed();

    expect(User::query()->whereKey($accountant->id)->exists())->toBeTrue();
});

it('removes only the accountant whose address is given', function () {
    User::factory()->create();
    $first = User::factory()->accountant()->create();
    $second = User::factory()->accountant()->create();

    $this->artisan('folio:remove-accountant', ['email' => strtoupper($second->email)])
        ->expectsConfirmation("Retirer l'accès de {$second->email} ?", 'yes')
        ->assertSuccessful();

    expect(User::query()->whereKey($first->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($second->id)->exists())->toBeFalse();
});

it('reports the absence of an accountant', function () {
    $owner = User::factory()->create();

    $this->artisan('folio:remove-accountant', ['email' => $owner->email])
        ->expectsOutputToContain('Aucun compte comptable')
        ->assertFailed();
});

it('keeps an accountant who has history and tells to deactivate instead', function () {
    User::factory()->create();
    $invoicing = User::factory()->accountant()->create(['can_invoice' => true]);
    $acted = User::factory()->accountant()->create();
    activity()->causedBy($acted)->log('something');

    foreach ([$invoicing, $acted] as $accountant) {
        $this->artisan('folio:remove-accountant', ['email' => $accountant->email])
            ->expectsOutputToContain('historique')
            ->assertFailed();

        expect(User::query()->whereKey($accountant->id)->exists())->toBeTrue();
    }
});

it('resets the second factor of any account from the console, owners included', function () {
    Mail::fake();
    $owner = User::factory()->withAppAuthentication()->withEmailAuthentication()->create();
    DB::table('sessions')->insert(['id' => 's-owner', 'user_id' => $owner->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    $this->artisan('folio:reset-mfa', ['email' => strtoupper($owner->email)])
        ->expectsConfirmation("Retirer toutes les méthodes de double authentification de {$owner->email} et fermer ses sessions ?", 'yes')
        ->assertSuccessful();

    expect($owner->fresh()->hasMfa())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $owner->id)->count())->toBe(0);
    Mail::assertQueued(SecurityAlertMail::class, fn ($mail) => $mail->hasTo($owner->email));
});

it('resets nothing without confirmation or for an unknown address', function () {
    $user = User::factory()->withAppAuthentication()->create();

    $this->artisan('folio:reset-mfa', ['email' => $user->email])
        ->expectsConfirmation("Retirer toutes les méthodes de double authentification de {$user->email} et fermer ses sessions ?", 'no')
        ->assertFailed();
    $this->artisan('folio:reset-mfa', ['email' => 'nobody@example.com'])->assertFailed();

    expect($user->fresh()->hasMfa())->toBeTrue();
});
