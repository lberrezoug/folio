<?php

use App\Enums\Access;
use App\Enums\Area;
use App\Enums\Role;
use App\Models\User;
use App\Policies\AccountingRecordPolicy;
use Illuminate\Database\Eloquent\MassAssignmentException;

/**
 * The single place where the rights of each role are written down.
 *
 * @return array<string, array<string, Access>>
 */
function accessMatrix(): array
{
    $w = Access::Write;
    $r = Access::Read;
    $n = Access::None;

    return [
        'owner' => ['crm' => $w, 'sales' => $w, 'missions' => $w, 'accounting' => $w, 'catalog' => $w, 'activity' => $w, 'settings' => $w],
        'accountant' => ['crm' => $n, 'sales' => $n, 'missions' => $n, 'accounting' => $r, 'catalog' => $n, 'activity' => $n, 'settings' => $n],
        'read_only_admin' => ['crm' => $r, 'sales' => $r, 'missions' => $r, 'accounting' => $r, 'catalog' => $r, 'activity' => $r, 'settings' => $n],
        'sales' => ['crm' => $w, 'sales' => $w, 'missions' => $r, 'accounting' => $n, 'catalog' => $r, 'activity' => $n, 'settings' => $n],
    ];
}

it('gives each role exactly the rights of the matrix', function () {
    foreach (Role::cases() as $role) {
        foreach (Area::cases() as $area) {
            expect($role->access($area))->toBe(accessMatrix()[$role->value][$area->value], "{$role->value} on {$area->value}");
        }
    }
});

it('covers every role and every area in the matrix', function () {
    expect(array_keys(accessMatrix()))->toEqualCanonicalizing(array_map(fn (Role $r) => $r->value, Role::cases()))
        ->and(array_keys(accessMatrix()['owner']))->toEqualCanonicalizing(array_map(fn (Area $a) => $a->value, Area::cases()));
});

it('orders the levels: write includes read', function () {
    expect(Access::Write->includes(Access::Read))->toBeTrue()
        ->and(Access::Read->includes(Access::Write))->toBeFalse()
        ->and(Access::None->includes(Access::Read))->toBeFalse()
        ->and(Access::None->includes(Access::None))->toBeTrue();
});

it('answers canView and canWrite from the role', function (Role $role) {
    $user = User::factory()->create();
    $user->role = $role;

    foreach (Area::cases() as $area) {
        $level = accessMatrix()[$role->value][$area->value];

        expect($user->canView($area))->toBe($level->includes(Access::Read), "view {$area->value}")
            ->and($user->canWrite($area))->toBe($level->includes(Access::Write), "write {$area->value}");
    }
})->with(Role::cases());

it('lets the invoicing box raise accounting to write for sales and accountant only', function (Role $role, bool $raised) {
    $user = User::factory()->create(['can_invoice' => true]);
    $user->role = $role;

    expect($user->canWrite(Area::Accounting))->toBe($raised)
        ->and($user->canView(Area::Accounting))->toBeTrue();
})->with([
    [Role::Owner, true],
    [Role::Accountant, true],
    [Role::Sales, true],
    [Role::ReadOnlyAdmin, false],
]);

it('keeps the invoicing box from opening anything else', function () {
    $user = User::factory()->create(['can_invoice' => true]);
    $user->role = Role::Sales;

    expect($user->canWrite(Area::Settings))->toBeFalse()
        ->and($user->canView(Area::Activity))->toBeFalse()
        ->and($user->canWrite(Area::Crm))->toBeTrue();
});

it('does nothing when the invoicing box is not ticked', function () {
    $user = User::factory()->create();
    $user->role = Role::Sales;

    expect($user->can_invoice)->toBeFalse()
        ->and($user->canView(Area::Accounting))->toBeFalse()
        ->and($user->canWrite(Area::Accounting))->toBeFalse();
});

it('does not accept the invoicing box in mass assignment', function () {
    $user = User::factory()->sales()->create();

    expect(fn () => $user->fill(['can_invoice' => true]))->toThrow(MassAssignmentException::class);
});

it('shows accounting records only to roles that may view accounting', function (Role $role, bool $sees) {
    $policy = new class extends AccountingRecordPolicy {};
    $user = User::factory()->create();
    $user->role = $role;

    expect($policy->viewAny($user))->toBe($sees)
        ->and($policy->view($user, $user))->toBe($sees);
})->with([
    [Role::Owner, true],
    [Role::Accountant, true],
    [Role::ReadOnlyAdmin, true],
    [Role::Sales, false],
]);
