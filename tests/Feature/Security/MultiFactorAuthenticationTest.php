<?php

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('shows nothing to a user without MFA and sends them to set it up', function (string $uri) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get($uri)
        ->assertRedirect(route('filament.app.auth.multi-factor-authentication.set-up-required'));
})->with([
    'tableau de bord' => '/app',
    'profil' => '/app/profile',
]);

it('shows the MFA setup page to a user without MFA', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('filament.app.auth.multi-factor-authentication.set-up-required'))
        ->assertOk();
});

it('opens the dashboard for a user with MFA', function () {
    $user = User::factory()->withAppAuthentication()->create();

    $this->actingAs($user)->get('/app')->assertOk();
});

it('does not log in without the MFA code when the password is correct', function () {
    $user = User::factory()->withAppAuthentication()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertNoRedirect();

    $this->assertGuest();
});

it('encrypts the TOTP secret in the database', function () {
    $user = User::factory()->withAppAuthentication()->create();

    $raw = DB::table('users')->where('id', $user->id)->value('app_authentication_secret');

    expect($raw)->not->toBe($user->getAppAuthenticationSecret())
        ->and(decrypt($raw, unserialize: false))->toBe($user->getAppAuthenticationSecret());
});
