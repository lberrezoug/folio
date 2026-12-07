<?php

use App\Actions\Users\UserAdministration;
use App\Actions\Users\UserAdministrationException;
use App\Enums\Role;
use App\Mail\SecurityAlertMail;
use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

function userAdminOwner(): User
{
    return User::factory()->withAppAuthentication()->create();
}

function userAdminService(): UserAdministration
{
    return app(UserAdministration::class);
}

function userAdminToken(string $url): string
{
    return basename((string) parse_url($url, PHP_URL_PATH));
}

function userAdminLogged(string $description): bool
{
    return Activity::query()->where('log_name', 'security')->where('description', $description)->exists();
}

beforeEach(fn () => Mail::fake());

// --- Invitations ---------------------------------------------------------

it('creates an invitation valid for 48 h without storing the token', function () {
    $owner = userAdminOwner();

    $issued = userAdminService()->invite($owner, 'Nadia Comptable', 'NADIA@Example.com', Role::Accountant);

    $token = userAdminToken($issued->url);
    $invitation = UserInvitation::query()->sole();

    expect($issued->url)->toContain('/invitations/')
        ->and($invitation->email)->toBe('nadia@example.com')
        ->and($invitation->role)->toBe(Role::Accountant)
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->token_hash)->not->toBe($token)
        ->and($invitation->expires_at->between(now()->addHours(47), now()->addHours(49)))->toBeTrue()
        ->and($invitation->invited_by)->toBe($owner->id)
        ->and(DB::table('user_invitations')->where('token_hash', $token)->exists())->toBeFalse();

    Mail::assertQueued(UserInvitationMail::class, fn (UserInvitationMail $mail) => $mail->hasTo('nadia@example.com'));
    expect(userAdminLogged('Invitation créée'))->toBeTrue();
});

it('never puts the token in the activity log', function () {
    $issued = userAdminService()->invite(userAdminOwner(), 'Nadia', 'nadia@example.com', Role::Owner);

    $token = userAdminToken($issued->url);
    $dump = Activity::query()->get()->toJson();

    expect($dump)->not->toContain($token);
});

it('refuses the invitation for an accountant or a deactivated owner', function (User $actor) {
    expect(fn () => userAdminService()->invite($actor, 'X', 'x@example.com', Role::Accountant))
        ->toThrow(UserAdministrationException::class);

    expect(UserInvitation::query()->count())->toBe(0);
})->with([
    'comptable' => fn () => User::factory()->accountant()->create(),
    'propriétaire désactivé' => fn () => User::factory()->disabled()->create(),
]);

it('refuses to invite an address already used or already invited', function () {
    $owner = userAdminOwner();
    $existing = User::factory()->accountant()->disabled()->create();

    userAdminService()->invite($owner, 'A', 'deja@example.com', Role::Accountant);

    expect(fn () => userAdminService()->invite($owner, 'B', $existing->email, Role::Accountant))
        ->toThrow(UserAdministrationException::class)
        ->and(fn () => userAdminService()->invite($owner, 'C', 'DEJA@example.com', Role::Owner))
        ->toThrow(UserAdministrationException::class);
});

it('creates the account on acceptance, with the invited role and the chosen password', function () {
    $issued = userAdminService()->invite(userAdminOwner(), 'Nadia', 'nadia@example.com', Role::Accountant);

    $user = userAdminService()->accept(userAdminToken($issued->url), 'Un-Mot-De-Passe-Solide-42');

    expect($user->email)->toBe('nadia@example.com')
        ->and($user->name)->toBe('Nadia')
        ->and($user->role)->toBe(Role::Accountant)
        ->and(Hash::check('Un-Mot-De-Passe-Solide-42', $user->password))->toBeTrue()
        ->and($user->getAppAuthenticationSecret())->toBeNull()
        ->and(UserInvitation::query()->sole()->accepted_at)->not->toBeNull();

    expect(userAdminLogged('Invitation acceptée'))->toBeTrue();
});

it('applies the Password::defaults rules on acceptance', function (string $weak) {
    $issued = userAdminService()->invite(userAdminOwner(), 'Nadia', 'nadia@example.com', Role::Accountant);

    expect(fn () => userAdminService()->accept(userAdminToken($issued->url), $weak))
        ->toThrow(ValidationException::class);

    expect(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse()
        ->and(UserInvitation::query()->sole()->accepted_at)->toBeNull();
})->with(['court' => 'Ab1', 'sans majuscule' => 'motdepasse-solide-42', 'sans chiffre' => 'Mot-De-Passe-Solide']);

it('refuses a link used a second time', function () {
    $issued = userAdminService()->invite(userAdminOwner(), 'Nadia', 'nadia@example.com', Role::Accountant);
    $token = userAdminToken($issued->url);

    userAdminService()->accept($token, 'Un-Mot-De-Passe-Solide-42');

    expect(fn () => userAdminService()->accept($token, 'Un-Autre-Mot-De-Passe-42'))
        ->toThrow(UserAdministrationException::class)
        ->and(User::query()->where('email', 'nadia@example.com')->count())->toBe(1);
});

it('refuses a link expired after 48 h', function () {
    $issued = userAdminService()->invite(userAdminOwner(), 'Nadia', 'nadia@example.com', Role::Accountant);
    $token = userAdminToken($issued->url);

    $this->travel(47)->hours();
    expect(userAdminService()->findPending($token))->not->toBeNull();

    $this->travel(2)->hours();
    expect(userAdminService()->findPending($token))->toBeNull()
        ->and(fn () => userAdminService()->accept($token, 'Un-Mot-De-Passe-Solide-42'))
        ->toThrow(UserAdministrationException::class)
        ->and(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse();
});

it('refuses a revoked link and logs the revocation', function () {
    $owner = userAdminOwner();
    $issued = userAdminService()->invite($owner, 'Nadia', 'nadia@example.com', Role::Accountant);
    $token = userAdminToken($issued->url);

    userAdminService()->revokeInvitation($owner, UserInvitation::query()->sole());

    expect(fn () => userAdminService()->accept($token, 'Un-Mot-De-Passe-Solide-42'))
        ->toThrow(UserAdministrationException::class)
        ->and(userAdminLogged('Invitation révoquée'))->toBeTrue();
});

it('invalidates the invitation whose author was deactivated or demoted', function (string $change) {
    $author = userAdminOwner();
    $other = userAdminOwner();

    $issued = userAdminService()->invite($author, 'Nadia', 'nadia@example.com', Role::Owner);
    $token = userAdminToken($issued->url);

    $change === 'désactivé'
        ? userAdminService()->deactivate($other, $author)
        : userAdminService()->changeRole($other, $author, Role::Accountant);

    expect(fn () => userAdminService()->accept($token, 'Un-Mot-De-Passe-Solide-42'))
        ->toThrow(UserAdministrationException::class)
        ->and(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse();
})->with(['désactivé', 'rétrogradé']);

it('refuses an unknown token', function () {
    expect(userAdminService()->findPending('inconnu'))->toBeNull()
        ->and(fn () => userAdminService()->accept('inconnu', 'Un-Mot-De-Passe-Solide-42'))
        ->toThrow(UserAdministrationException::class);
});

it('does not revoke an already accepted invitation', function () {
    $owner = userAdminOwner();
    $invitation = UserInvitation::factory()->accepted()->create();

    expect(fn () => userAdminService()->revokeInvitation($owner, $invitation))
        ->toThrow(UserAdministrationException::class);
});

// --- Roles, deactivation, deletion ---------------------------------------

it('allows several owners and changes another account\'s role', function () {
    $alice = userAdminOwner();
    $bob = userAdminOwner();

    userAdminService()->changeRole($alice, $bob, Role::Accountant);
    expect($bob->fresh()->role)->toBe(Role::Accountant)
        ->and(userAdminLogged('Rôle modifié'))->toBeTrue();

    userAdminService()->changeRole($alice, $bob, Role::Owner);
    expect($bob->fresh()->role)->toBe(Role::Owner);
});

it('forbids acting on one\'s own account', function (string $method) {
    $alice = userAdminOwner();
    userAdminOwner();

    $call = fn () => $method === 'changeRole'
        ? userAdminService()->changeRole($alice, $alice, Role::Accountant)
        : userAdminService()->{$method}($alice, $alice);

    expect($call)->toThrow(UserAdministrationException::class);

    $alice->refresh();
    expect($alice->role)->toBe(Role::Owner)->and($alice->isActive())->toBeTrue();
})->with(['changeRole', 'deactivate', 'delete']);

it('never leaves the account without an active owner', function () {
    $alice = userAdminOwner();
    $bobStale = userAdminOwner();
    $bobAsSeenByAlice = User::query()->findOrFail($bobStale->id);

    // Alice deactivates Bob; Bob (stale object, still "owner" in memory) tries to reach her.
    userAdminService()->deactivate($alice, $bobAsSeenByAlice);

    expect(fn () => userAdminService()->deactivate($bobStale, $alice))
        ->toThrow(UserAdministrationException::class)
        ->and(fn () => userAdminService()->changeRole($bobStale, $alice, Role::Accountant))
        ->toThrow(UserAdministrationException::class)
        ->and(fn () => userAdminService()->delete($bobStale, $alice))
        ->toThrow(UserAdministrationException::class);

    expect(User::query()->activeOwners()->count())->toBe(1)
        ->and($alice->fresh()->isActive())->toBeTrue();
});

it('refuses any management action to an accountant', function () {
    $accountant = User::factory()->accountant()->create();
    $target = userAdminOwner();

    expect(fn () => userAdminService()->deactivate($accountant, $target))
        ->toThrow(UserAdministrationException::class)
        ->and(fn () => userAdminService()->changeRole($accountant, $target, Role::Accountant))
        ->toThrow(UserAdministrationException::class)
        ->and(fn () => userAdminService()->delete($accountant, $target))
        ->toThrow(UserAdministrationException::class);

    expect($target->fresh()->isActive())->toBeTrue()->and($target->fresh()->isOwner())->toBeTrue();
});

it('deactivates an account, closes its sessions and prevents it from logging in', function () {
    $alice = userAdminOwner();
    $nadia = User::factory()->accountant()->withAppAuthentication()->create(['remember_token' => 'ancien']);

    DB::table('sessions')->insert([
        'id' => 'session-de-nadia', 'user_id' => $nadia->id, 'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest', 'payload' => '', 'last_activity' => time(),
    ]);

    userAdminService()->deactivate($alice, $nadia);

    $nadia->refresh();
    expect($nadia->isActive())->toBeFalse()
        ->and($nadia->remember_token)->not->toBe('ancien')
        ->and(DB::table('sessions')->where('user_id', $nadia->id)->count())->toBe(0)
        ->and(userAdminLogged('Compte désactivé'))->toBeTrue();

    $this->actingAs($nadia)->get('/app')->assertForbidden();
});

it('reactivates a deactivated account', function () {
    $alice = userAdminOwner();
    $nadia = User::factory()->accountant()->disabled()->create();

    userAdminService()->reactivate($alice, $nadia);

    expect($nadia->fresh()->isActive())->toBeTrue()
        ->and(userAdminLogged('Compte réactivé'))->toBeTrue();
});

it('deletes an account without history but refuses one that left traces', function () {
    $alice = userAdminOwner();
    $vierge = User::factory()->accountant()->create();
    $actif = User::factory()->accountant()->create();
    activity('crm')->causedBy($actif)->log('Création');

    userAdminService()->delete($alice, $vierge);

    expect(User::query()->whereKey($vierge->id)->exists())->toBeFalse()
        ->and(userAdminLogged('Compte supprimé'))->toBeTrue();

    expect(fn () => userAdminService()->delete($alice, $actif))
        ->toThrow(UserAdministrationException::class);
    expect(User::query()->whereKey($actif->id)->exists())->toBeTrue();
});

it('warns the other owners, not the author, of a deactivation', function () {
    $alice = userAdminOwner();
    $bob = userAdminOwner();
    $nadia = User::factory()->accountant()->create();

    userAdminService()->deactivate($alice, $nadia);

    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo($bob->email));
    Mail::assertNotQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo($alice->email));
});

it('ticks and unticks the invoicing right of a sales user, logs it and alerts the other owners', function () {
    Mail::fake();
    $owner = userAdminOwner();
    $other = userAdminOwner();
    $sales = User::factory()->sales()->create();

    userAdminService()->setInvoicing($owner, $sales, true);

    expect($sales->fresh()->can_invoice)->toBeTrue()
        ->and(Activity::query()->where('description', 'Droit de facturation accordé')->count())->toBe(1);
    Mail::assertQueued(SecurityAlertMail::class, fn ($mail) => $mail->hasTo($other->email));

    userAdminService()->setInvoicing($owner, $sales, false);

    expect($sales->fresh()->can_invoice)->toBeFalse()
        ->and(Activity::query()->where('description', 'Droit de facturation retiré')->count())->toBe(1);
});

it('logs nothing when the invoicing right does not change', function () {
    $owner = userAdminOwner();
    $accountant = User::factory()->accountant()->create();

    userAdminService()->setInvoicing($owner, $accountant, false);

    expect(Activity::query()->where('description', 'like', 'Droit de facturation%')->count())->toBe(0);
});

it('refuses the invoicing right to roles that cannot hold it', function (Role $role) {
    $target = User::factory()->create();
    $target->role = $role;
    $target->save();

    userAdminService()->setInvoicing(userAdminOwner(), $target, true);
})->with([Role::ReadOnlyAdmin, Role::Owner])->throws(UserAdministrationException::class);

it('lets only an active owner change the invoicing right', function () {
    $sales = User::factory()->sales()->create();

    userAdminService()->setInvoicing(User::factory()->accountant()->create(), $sales, true);
})->throws(UserAdministrationException::class);

it('clears the invoicing right when the role changes', function () {
    $owner = userAdminOwner();
    $sales = User::factory()->sales()->create(['can_invoice' => true]);

    userAdminService()->changeRole($owner, $sales, Role::Accountant);

    expect($sales->fresh()->can_invoice)->toBeFalse();
});

it('resets the second factor of another user, closes the sessions, logs it and alerts the other owners', function () {
    Mail::fake();
    $owner = userAdminOwner();
    $other = userAdminOwner();
    $sales = User::factory()->sales()->withAppAuthentication()->withEmailAuthentication()->create();
    DB::table('sessions')->insert(['id' => 's-sales', 'user_id' => $sales->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    userAdminService()->resetMfa($owner, $sales);

    $fresh = $sales->fresh();
    expect($fresh->hasMfa())->toBeFalse()
        ->and($fresh->has_email_authentication)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $sales->id)->count())->toBe(0)
        ->and(Activity::query()->where('description', 'Double authentification réinitialisée')->count())->toBe(1);
    Mail::assertQueued(SecurityAlertMail::class, fn ($mail) => $mail->hasTo($other->email));
    // The person whose second factor was reset is told too.
    Mail::assertQueued(SecurityAlertMail::class, fn ($mail) => $mail->hasTo($sales->email));
});

it('leaves the second factor of an owner to the console', function () {
    $owner = userAdminOwner();
    $other = userAdminOwner();

    userAdminService()->resetMfa($owner, $other);
})->throws(UserAdministrationException::class);

it('lets only an active owner reset a second factor', function () {
    $sales = User::factory()->sales()->withAppAuthentication()->create();

    userAdminService()->resetMfa(User::factory()->accountant()->create(), $sales);
})->throws(UserAdministrationException::class);
