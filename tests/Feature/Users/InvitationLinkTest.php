<?php

use App\Actions\Users\UserAdministration;
use App\Enums\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * @return array{0: string, 1: string} signed page link, token
 */
function invitationLinkIssue(Role $role = Role::Accountant): array
{
    Mail::fake();

    $owner = User::factory()->withAppAuthentication()->create();
    $issued = app(UserAdministration::class)->invite($owner, 'Nadia', 'nadia@example.com', $role);

    return [$issued->url, basename((string) parse_url($issued->url, PHP_URL_PATH))];
}

function invitationLinkAcceptUrl(string $token): string
{
    return URL::temporarySignedRoute('invitations.accept', now()->addHour(), ['token' => $token]);
}

it('shows the password form, without caching', function () {
    [$url] = invitationLinkIssue();

    $response = $this->get($url)->assertOk()->assertSee('Nadia')->assertSee('nadia@example.com');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses an unsigned link or one with a tampered signature', function () {
    [$url, $token] = invitationLinkIssue();

    $this->get(route('invitations.show', ['token' => $token]))->assertForbidden();
    $this->get($url.'0')->assertForbidden();
});

it('refuses the link after 48 h', function () {
    [$url] = invitationLinkIssue();

    $this->travel(49)->hours();

    $this->get($url)->assertForbidden();
});

it('creates the account then redirects to the login', function () {
    [$url, $token] = invitationLinkIssue();

    $this->post(invitationLinkAcceptUrl($token), [
        'password' => 'Un-Mot-De-Passe-Solide-42',
        'password_confirmation' => 'Un-Mot-De-Passe-Solide-42',
    ])->assertRedirect(route('filament.app.auth.login'));

    $user = User::query()->where('email', 'nadia@example.com')->firstOrFail();

    expect($user->role)->toBe(Role::Accountant);

    // The link is consumed: the page and a new submission answer "non valable".
    $this->get($url)->assertStatus(410);
    $this->post(invitationLinkAcceptUrl($token), [
        'password' => 'Un-Autre-Mot-De-Passe-42',
        'password_confirmation' => 'Un-Autre-Mot-De-Passe-42',
    ])->assertStatus(410);

    expect(User::query()->where('email', 'nadia@example.com')->count())->toBe(1);
});

it('enforces two-factor authentication on first login', function () {
    [, $token] = invitationLinkIssue(Role::Owner);

    $this->post(invitationLinkAcceptUrl($token), [
        'password' => 'Un-Mot-De-Passe-Solide-42',
        'password_confirmation' => 'Un-Mot-De-Passe-Solide-42',
    ]);

    $user = User::query()->where('email', 'nadia@example.com')->firstOrFail();

    expect($user->getAppAuthenticationSecret())->toBeNull();

    $response = $this->actingAs($user)->get('/app');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('multi-factor');
});

it('refuses a weak or badly confirmed password without creating an account', function (string $password, string $confirmation) {
    [$url, $token] = invitationLinkIssue();

    $this->from($url)->post(invitationLinkAcceptUrl($token), [
        'password' => $password,
        'password_confirmation' => $confirmation,
    ])->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse()
        ->and(UserInvitation::query()->sole()->accepted_at)->toBeNull();
})->with([
    'too short' => ['Ab1', 'Ab1'],
    'no uppercase letter' => ['motdepasse-solide-42', 'motdepasse-solide-42'],
    'different confirmation' => ['Un-Mot-De-Passe-Solide-42', 'Un-Mot-De-Passe-Solide-43'],
]);

it('answers the same for an unknown, revoked or already expired token', function () {
    [$url, $token] = invitationLinkIssue();

    UserInvitation::query()->update(['revoked_at' => now()]);
    $this->get($url)->assertStatus(410);

    $unknown = URL::temporarySignedRoute('invitations.show', now()->addHour(), ['token' => 'inconnu']);
    $this->get($unknown)->assertStatus(410);

    $this->post(invitationLinkAcceptUrl($token), [
        'password' => 'Un-Mot-De-Passe-Solide-42',
        'password_confirmation' => 'Un-Mot-De-Passe-Solide-42',
    ])->assertStatus(410);

    expect(User::query()->where('email', 'nadia@example.com')->exists())->toBeFalse();
});

it('limits the number of attempts on the public page', function () {
    [$url] = invitationLinkIssue();

    foreach (range(1, 10) as $ignored) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertStatus(429);
});
