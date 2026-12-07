<?php

use App\Enums\Area;
use App\Models\User;

it('says read-only to the accounts that cannot change anything', function (string $state, bool $invoicing) {
    $this->actingAs(User::factory()->withAppAuthentication()->{$state}()->create(['can_invoice' => $invoicing]));

    $this->get('/app')->assertOk()->assertSee(__('users.read_only.title'));
})->with([['readOnlyAdmin', false], ['accountant', false]]);

it('stays silent for accounts that can write', function (string $state, bool $invoicing) {
    $this->actingAs(User::factory()->withAppAuthentication()->{$state}()->create(['can_invoice' => $invoicing]));

    $this->get('/app')->assertOk()->assertDontSee(__('users.read_only.title'));
})->with([['sales', false], ['accountant', true]]);

it('stays silent for the owner', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $this->get('/app')->assertOk()->assertDontSee(__('users.read_only.title'));
});

it('knows who is read-only', function () {
    expect(User::factory()->readOnlyAdmin()->make()->isReadOnly())->toBeTrue()
        ->and(User::factory()->accountant()->make(['can_invoice' => false])->isReadOnly())->toBeTrue()
        ->and(User::factory()->accountant()->make(['can_invoice' => true])->isReadOnly())->toBeFalse()
        ->and(User::factory()->sales()->make()->isReadOnly())->toBeFalse()
        ->and(User::factory()->make()->canWrite(Area::Settings))->toBeTrue();
});
