<?php

use App\Enums\Area;
use App\Enums\Role;
use App\Models\User;
use App\Policies\AreaPolicy;
use Illuminate\Database\Eloquent\MassAssignmentException;

it('creates the owner with the owner role by default', function () {
    $user = User::factory()->create();

    expect($user->fresh()->role)->toBe(Role::Owner)
        ->and($user->isOwner())->toBeTrue();
});

it('does not accept the role in mass assignment', function () {
    $user = User::factory()->accountant()->create();

    expect(fn () => $user->fill(['role' => Role::Owner->value]))
        ->toThrow(MassAssignmentException::class)
        ->and($user->role)->toBe(Role::Accountant);
});

it('lets the owner do everything except permanent deletion', function () {
    $policy = new class extends AreaPolicy
    {
        protected function area(): Area
        {
            return Area::Crm;
        }
    };
    $owner = User::factory()->create();

    expect($policy->viewAny($owner))->toBeTrue()
        ->and($policy->view($owner, $owner))->toBeTrue()
        ->and($policy->create($owner))->toBeTrue()
        ->and($policy->update($owner, $owner))->toBeTrue()
        ->and($policy->delete($owner, $owner))->toBeTrue()
        ->and($policy->restore($owner, $owner))->toBeTrue()
        ->and($policy->reorder($owner))->toBeTrue()
        ->and($policy->forceDelete($owner, $owner))->toBeFalse()
        ->and($policy->forceDeleteAny($owner))->toBeFalse();
});

it('lets the accountant neither see nor write anything outside accounting records', function () {
    $policy = new class extends AreaPolicy
    {
        protected function area(): Area
        {
            return Area::Crm;
        }
    };
    $accountant = User::factory()->accountant()->create();

    expect($policy->viewAny($accountant))->toBeFalse()
        ->and($policy->view($accountant, $accountant))->toBeFalse()
        ->and($policy->create($accountant))->toBeFalse()
        ->and($policy->update($accountant, $accountant))->toBeFalse()
        ->and($policy->delete($accountant, $accountant))->toBeFalse()
        ->and($policy->deleteAny($accountant))->toBeFalse()
        ->and($policy->restore($accountant, $accountant))->toBeFalse()
        ->and($policy->reorder($accountant))->toBeFalse();
});
