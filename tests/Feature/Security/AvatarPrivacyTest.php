<?php

use App\Models\User;
use Filament\Facades\Filament;

it('generates the avatar locally, without calling a third-party service', function () {
    $user = User::factory()->withAppAuthentication()->create(['name' => 'Karim <b>Benali</b>']);

    $url = Filament::getUserAvatarUrl($user);

    expect($url)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($url, strlen('data:image/svg+xml;base64,'))))
        ->toContain('>KB<')
        ->not->toContain('<b>');

    $this->actingAs($user)->get('/app')
        ->assertOk()
        ->assertDontSee('ui-avatars.com');
});
