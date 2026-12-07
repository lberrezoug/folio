<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('hashes passwords with Argon2id', function () {
    $user = User::factory()->create(['password' => 'Un-mot-de-passe-1']);

    expect(Hash::info($user->password)['algoName'])->toBe('argon2id')
        ->and(Hash::check('Un-mot-de-passe-1', $user->password))->toBeTrue();
});
