<?php

use Illuminate\Support\Facades\Route;

it('redirects a guest to the login', function (string $uri) {
    $this->get($uri)->assertRedirect();

    $this->followingRedirects()
        ->get($uri)
        ->assertOk()
        ->assertSee('Folio');

    expect(url()->current())->toEndWith('/app/login');
})->with([
    'accueil' => '/',
    'panneau' => '/app',
    'profil' => '/app/profile',
    'configuration MFA' => '/app/multi-factor-authentication/set-up',
    'page inconnue' => '/une-page-qui-n-existe-pas',
    'sous-page inconnue' => '/app/inconnue',
]);

it('exposes neither registration nor password reset', function () {
    expect(Route::has('filament.app.auth.register'))->toBeFalse()
        ->and(Route::has('filament.app.auth.password-reset.request'))->toBeFalse();

    $this->get('/app/register')->assertRedirect(route('filament.app.auth.login'));
});
