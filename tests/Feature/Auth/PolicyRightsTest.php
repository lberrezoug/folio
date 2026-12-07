<?php

use App\Enums\Access;
use App\Enums\Area;
use App\Enums\Role;
use App\Models\SalesDocument;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Policies\AreaPolicy;
use App\Policies\DunningDraftPolicy;
use App\Policies\SalesDocumentPolicy;

/**
 * @return list<class-string>
 */
function areaPolicies(): array
{
    $classes = [];

    foreach (glob(app_path('Policies/*Policy.php')) ?: [] as $file) {
        $class = 'App\\Policies\\'.basename($file, '.php');

        if (is_subclass_of($class, AreaPolicy::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $classes[] = $class;
        }
    }

    return $classes;
}

function userWithRole(Role $role, bool $invoicing = false): User
{
    $user = User::factory()->create(['can_invoice' => $invoicing]);
    $user->role = $role;

    return $user;
}

it('keeps the owner test out of every policy except account management', function () {
    foreach (glob(app_path('Policies/*Policy.php')) ?: [] as $file) {
        if (in_array(basename($file), ['UserPolicy.php', 'UserInvitationPolicy.php'], true)) {
            continue;
        }

        expect(file_get_contents($file))->not->toContain('isOwner(', basename($file).' tests the owner directly');
    }
});

it('lists, creates and deletes in bulk according to the area of the policy', function (Role $role) {
    $user = userWithRole($role);

    foreach (areaPolicies() as $class) {
        $policy = new $class;
        $area = (new ReflectionMethod($policy, 'area'))->invoke($policy);
        $label = class_basename($class)." for {$role->value}";

        // Whatever a policy narrows, it never grants more than the area allows.
        if (! $user->canView($area)) {
            expect($policy->viewAny($user))->toBeFalse($label.' viewAny');
        }

        if (! $user->canWrite($area)) {
            expect($policy->create($user))->toBeFalse($label.' create')
                ->and($policy->deleteAny($user))->toBeFalse($label.' deleteAny')
                ->and($policy->restoreAny($user))->toBeFalse($label.' restoreAny')
                ->and($policy->reorder($user))->toBeFalse($label.' reorder');
        }

        expect($policy->forceDeleteAny($user))->toBeFalse($label.' forceDeleteAny');
    }
})->with(Role::cases());

it('lets the owner into every area policy where the policy allows anything', function () {
    $owner = userWithRole(Role::Owner);

    foreach (areaPolicies() as $class) {
        $policy = new $class;

        expect($policy->viewAny($owner))->toBeTrue(class_basename($class));
    }
});

it('reads the activity log only where the role has access to the activity area', function (Role $role) {
    $user = userWithRole($role);

    expect((new ActivityPolicy)->viewAny($user))->toBe($user->canView(Area::Activity))
        ->and((new ActivityPolicy)->create($user))->toBeFalse();
})->with(Role::cases());

it('hands dunning to those who may write on accounting only', function (Role $role, bool $invoicing, bool $expected) {
    $user = userWithRole($role, $invoicing);

    expect((new DunningDraftPolicy)->viewAny($user))->toBe($expected);
})->with([
    [Role::Owner, false, true],
    [Role::Accountant, false, false],
    [Role::Accountant, true, true],
    [Role::Sales, false, false],
    [Role::Sales, true, true],
    [Role::ReadOnlyAdmin, true, false],
]);

it('never gives write to a read-only administrator, whatever the box says', function () {
    $user = userWithRole(Role::ReadOnlyAdmin, true);

    foreach (Area::cases() as $area) {
        expect($user->access($area))->not->toBe(Access::Write, $area->value);
    }
});

it('lets sales issue a quote but invoice from it only with the invoicing box', function (bool $invoicing, bool $canInvoice) {
    $sales = userWithRole(Role::Sales, $invoicing);
    $draft = SalesDocument::factory()->draft()->create();
    $accepted = SalesDocument::factory()->accepted()->create();
    $policy = new SalesDocumentPolicy;

    expect($policy->issue($sales, $draft))->toBeTrue()
        ->and($policy->createProforma($sales, $accepted))->toBeTrue()
        ->and($policy->createDepositInvoice($sales, $accepted))->toBe($canInvoice)
        ->and($policy->createBalanceInvoice($sales, $accepted))->toBe($canInvoice);
})->with([[false, false], [true, true]]);

it('keeps invoicing from a quote closed to the accountant without the box', function () {
    $accepted = SalesDocument::factory()->accepted()->create();
    $policy = new SalesDocumentPolicy;

    expect($policy->createDepositInvoice(userWithRole(Role::Accountant), $accepted))->toBeFalse()
        ->and($policy->createProforma(userWithRole(Role::Accountant), $accepted))->toBeFalse();
});
