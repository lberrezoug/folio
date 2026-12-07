<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;

it('renews each account\'s remember_token to invalidate old cookies', function () {
    $owner = User::factory()->create(['remember_token' => 'ancien-jeton-proprietaire']);
    $accountant = User::factory()->accountant()->create(['remember_token' => null]);

    /** @var Migration $migration */
    $migration = require database_path('migrations/2026_11_06_100020_rotate_remember_tokens.php');
    $migration->up();

    $ownerToken = $owner->fresh()->remember_token;
    $accountantToken = $accountant->fresh()->remember_token;

    expect($ownerToken)->not->toBe('ancien-jeton-proprietaire')
        ->and(strlen((string) $ownerToken))->toBe(60)
        ->and(strlen((string) $accountantToken))->toBe(60)
        ->and($ownerToken)->not->toBe($accountantToken);
});
