<?php

use App\Enums\Role;
use App\Filament\Resources\UserInvitations\Pages\ListUserInvitations;
use App\Filament\Resources\UserInvitations\UserInvitationResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserInvitation;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// Factory password: "password".

beforeEach(fn () => Mail::fake());

it('reserves the management screens for active owners', function (User $user, bool $allowed) {
    $this->actingAs($user);

    foreach ([UserResource::getUrl('index'), UserInvitationResource::getUrl('index')] as $url) {
        $allowed ? $this->get($url)->assertOk() : $this->get($url)->assertForbidden();
    }
})->with([
    'owner' => [fn () => User::factory()->withAppAuthentication()->create(), true],
    'accountant' => [fn () => User::factory()->accountant()->withAppAuthentication()->create(), false],
    'disabled owner' => [fn () => User::factory()->disabled()->withAppAuthentication()->create(), false],
]);

it('spells out the policy rules: no action on one\'s own account', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->accountant()->create();
    $accountant = User::factory()->accountant()->create();

    expect($alice->can('viewAny', User::class))->toBeTrue()
        ->and($alice->can('create', User::class))->toBeTrue()
        ->and($alice->can('update', $bob))->toBeTrue()
        ->and($alice->can('delete', $bob))->toBeTrue()
        ->and($alice->can('update', $alice))->toBeFalse()
        ->and($alice->can('delete', $alice))->toBeFalse()
        ->and($alice->can('forceDelete', $bob))->toBeFalse()
        ->and($alice->can('deleteAny', User::class))->toBeFalse()
        ->and($accountant->can('viewAny', User::class))->toBeFalse()
        ->and($accountant->can('create', User::class))->toBeFalse()
        ->and($accountant->can('update', $bob))->toBeFalse()
        ->and($accountant->can('delete', $bob))->toBeFalse()
        ->and($accountant->can('viewAny', UserInvitation::class))->toBeFalse();
});

it('closes the screen to an accountant even when calling the component directly', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    Livewire::test(ListUsers::class)->assertForbidden();
    Livewire::test(ListUserInvitations::class)->assertForbidden();
});

it('invites a person and shows the link only once', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($owner);

    Livewire::test(ListUsers::class)
        ->callAction('invite', [
            'name' => 'Nadia',
            'email' => 'nadia@example.com',
            'role' => Role::Accountant->value,
            'current_password' => 'password',
        ])
        ->assertHasNoActionErrors()
        ->assertActionMounted('showInvitationLink');

    $invitation = UserInvitation::query()->sole();

    expect($invitation->email)->toBe('nadia@example.com')
        ->and($invitation->role)->toBe(Role::Accountant);

    Mail::assertQueued(UserInvitationMail::class, fn (UserInvitationMail $mail) => $mail->hasTo('nadia@example.com'));
});

it('requires the author\'s password before inviting', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ListUsers::class)
        ->callAction('invite', [
            'name' => 'Nadia',
            'email' => 'nadia@example.com',
            'role' => Role::Owner->value,
            'current_password' => 'mauvais',
        ])
        ->assertHasActionErrors(['current_password']);

    expect(UserInvitation::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('requires the author\'s password before changing a role, deactivating or deleting', function (string $action, array $data) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $target = User::factory()->accountant()->create();

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make($action)->table($target), [...$data, 'current_password' => 'mauvais'])
        ->assertHasActionErrors(['current_password']);

    $target->refresh();
    expect($target->role)->toBe(Role::Accountant)
        ->and($target->isActive())->toBeTrue()
        ->and(User::query()->whereKey($target->id)->exists())->toBeTrue();
})->with([
    'role' => ['changeRole', ['role' => Role::Owner->value]],
    'deactivation' => ['deactivate', []],
    'deletion' => ['deleteUser', []],
]);

it('changes a role, deactivates then reactivates with the correct password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $target = User::factory()->accountant()->create();

    $page = Livewire::test(ListUsers::class);

    $page->callAction(TestAction::make('changeRole')->table($target), ['role' => Role::Owner->value, 'current_password' => 'password'])
        ->assertHasNoActionErrors();
    expect($target->fresh()->role)->toBe(Role::Owner);

    $page->callAction(TestAction::make('deactivate')->table($target), ['current_password' => 'password'])
        ->assertHasNoActionErrors();
    expect($target->fresh()->isActive())->toBeFalse();

    $page->callAction(TestAction::make('reactivate')->table($target), ['current_password' => 'password'])
        ->assertHasNoActionErrors();
    expect($target->fresh()->isActive())->toBeTrue();
});

it('hides the actions on one\'s own account', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($owner);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('changeRole')->table($owner))
        ->assertActionHidden(TestAction::make('deactivate')->table($owner))
        ->assertActionHidden(TestAction::make('deleteUser')->table($owner));
});

it('revokes a pending invitation from the invitations screen', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $pending = UserInvitation::factory()->create();
    $accepted = UserInvitation::factory()->accepted()->create();

    Livewire::test(ListUserInvitations::class)
        ->assertActionHidden(TestAction::make('revoke')->table($accepted))
        ->callAction(TestAction::make('revoke')->table($pending), ['current_password' => 'password'])
        ->assertHasNoActionErrors();

    expect($pending->fresh()->revoked_at)->not->toBeNull()
        ->and(Activity::query()->where('description', 'Invitation révoquée')->exists())->toBeTrue();
});

it('shows the invoicing action for sales and accountants only, and sets it with the password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $sales = User::factory()->sales()->create();
    $reader = User::factory()->readOnlyAdmin()->create();

    $page = Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('invoicing')->table($reader))
        ->assertActionVisible(TestAction::make('invoicing')->table($sales));

    $page->callAction(TestAction::make('invoicing')->table($sales), ['can_invoice' => true, 'current_password' => 'wrong'])
        ->assertHasActionErrors();
    expect($sales->fresh()->can_invoice)->toBeFalse();

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('invoicing')->table($sales), ['can_invoice' => true, 'current_password' => 'password'])
        ->assertHasNoActionErrors();
    expect($sales->fresh()->can_invoice)->toBeTrue();
});

it('lets the owner invite a sales user and a read-only administrator', function () {
    Mail::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    foreach ([Role::Sales, Role::ReadOnlyAdmin, Role::Accountant, Role::Accountant] as $i => $role) {
        Livewire::test(ListUsers::class)
            ->callAction('invite', ['name' => "Person {$i}", 'email' => "person{$i}@example.com", 'role' => $role->value, 'locale' => 'en', 'current_password' => 'password'])
            ->assertHasNoActionErrors();
    }

    expect(UserInvitation::query()->count())->toBe(4);
});

it('offers the second-factor reset for other users but not for owners, and runs it with the password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $sales = User::factory()->sales()->withAppAuthentication()->create();
    $otherOwner = User::factory()->withAppAuthentication()->create();

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('resetMfa')->table($otherOwner))
        ->callAction(TestAction::make('resetMfa')->table($sales), ['current_password' => 'password'])
        ->assertHasNoActionErrors();

    expect($sales->fresh()->hasMfa())->toBeFalse();
});
