<?php

use App\Enums\Area;
use App\Enums\Role;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Policies\AreaPolicy;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\Gate;

/**
 * Every resource of the panel, whatever the role: nothing opens or writes beyond the access matrix.
 *
 * @return list<class-string<resource>>
 */
function panelResources(): array
{
    return array_values(array_filter(
        Filament::getPanel('app')->getResources(),
        fn (string $resource): bool => is_subclass_of($resource, Resource::class),
    ));
}

it('never lets a role without write access create from a resource', function (Role $role) {
    $user = User::factory()->create();
    $user->role = $role;
    $this->actingAs($user);

    foreach (panelResources() as $resource) {
        $model = $resource::getModel();
        $policy = Gate::getPolicyFor($model);

        if ($policy instanceof AreaPolicy) {
            $area = (new ReflectionMethod($policy, 'area'))->invoke($policy);

            if (! $user->canWrite($area)) {
                expect($resource::canCreate())->toBeFalse("{$role->value} creates {$resource}");
            }

            if (! $user->canView($area)) {
                expect($resource::canViewAny())->toBeFalse("{$role->value} views {$resource}");
            }
        }
    }
})->with([Role::ReadOnlyAdmin, Role::Sales, Role::Accountant]);

it('keeps accounting resources closed to sales and open to the accountant', function () {
    $sales = User::factory()->sales()->create();
    $accountant = User::factory()->accountant()->create();

    foreach ([InvoiceResource::class, PaymentResource::class] as $resource) {
        $this->actingAs($sales);
        expect($resource::canViewAny())->toBeFalse($resource);

        $this->actingAs($accountant);
        expect($resource::canViewAny())->toBeTrue($resource)
            ->and($resource::canCreate())->toBeFalse($resource);
    }
});

it('opens the account area to the owner only', function (Role $role) {
    $user = User::factory()->create();
    $user->role = $role;
    $this->actingAs($user);

    expect(UserResource::canViewAny())->toBe($role === Role::Owner)
        ->and($user->canView(Area::Settings))->toBe($role === Role::Owner);
})->with(Role::cases());
