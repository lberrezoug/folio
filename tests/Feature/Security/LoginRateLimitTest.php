<?php

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use App\Support\Auth\LoginLockout;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function attemptLogin(string $email, string $password): Testable
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

it('blocks login after 5 failures, even with the correct password', function () {
    $user = User::factory()->withAppAuthentication()->create();

    foreach (range(1, LoginLockout::FAILURES_PER_STEP) as $attempt) {
        attemptLogin($user->email, 'mauvais-mot-de-passe')->assertHasFormErrors(['email']);
    }

    attemptLogin($user->email, 'password')
        ->assertHasFormErrors(['email'])
        ->assertSee('Trop de tentatives');

    $this->assertGuest();
});

it('frees login once the lockout has elapsed', function () {
    $user = User::factory()->withAppAuthentication()->create();

    foreach (range(1, LoginLockout::FAILURES_PER_STEP) as $attempt) {
        attemptLogin($user->email, 'mauvais-mot-de-passe');
    }

    $this->travel(LoginLockout::LOCKOUT_SECONDS[0] + 1)->seconds();

    attemptLogin($user->email, 'password')->assertHasNoFormErrors();
});
