<?php

use App\Filament\Support\PasswordConfirmation;
use App\Models\User;
use App\Rules\CurrentPasswordThrottled;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->user = User::factory()->create(['password' => 'Bon-mot-de-passe-2026']);
    $this->actingAs($this->user);
    RateLimiter::clear('password-confirm:'.$this->user->id);
});

function passwordConfirmationValidate(string $password): Illuminate\Validation\Validator
{
    return Validator::make(['password' => $password], ['password' => [new CurrentPasswordThrottled]]);
}

it('accepts the logged-in user\'s password', function () {
    expect(passwordConfirmationValidate('Bon-mot-de-passe-2026')->passes())->toBeTrue();
});

it('refuses a wrong password and logs it', function () {
    $validator = passwordConfirmationValidate('mauvais');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('password'))->toBe('Mot de passe incorrect.');

    $activity = Activity::query()->where('log_name', 'security')->latest('id')->first();

    expect($activity?->description)->toBe('Mot de passe redemandé : échec')
        ->and($activity?->causer_id)->toBe($this->user->id)
        ->and(json_encode($activity?->properties))->not->toContain('mauvais');
});

it('locks after five failures, even with the correct password', function () {
    foreach (range(1, 5) as $attempt) {
        passwordConfirmationValidate('mauvais')->fails();
    }

    $validator = passwordConfirmationValidate('Bon-mot-de-passe-2026');

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('password'))->toContain('Trop d\'essais');
});

it('resets the counter after a success', function () {
    foreach (range(1, 4) as $attempt) {
        passwordConfirmationValidate('mauvais')->fails();
    }

    expect(passwordConfirmationValidate('Bon-mot-de-passe-2026')->passes())->toBeTrue()
        ->and(RateLimiter::attempts('password-confirm:'.$this->user->id))->toBe(0);
});

it('refuses without a logged-in user', function () {
    auth()->logout();

    expect(passwordConfirmationValidate('Bon-mot-de-passe-2026')->fails())->toBeTrue();
});

it('provides a required, non-prefilled password field', function () {
    $field = PasswordConfirmation::field();

    expect($field)->toBeInstanceOf(TextInput::class)
        ->and($field->getName())->toBe('current_password')
        ->and($field->isPassword())->toBeTrue()
        ->and($field->isDehydrated())->toBeFalse();
});
