<?php

use App\Filament\Pages\Security\ActiveSessions;
use App\Models\ActiveSession;
use App\Models\User;
use App\Support\Auth\UserAgentLabel;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->owner = User::factory()->withAppAuthentication()->create(['name' => 'Karim']);
    $this->accountant = User::factory()->accountant()->withAppAuthentication()->create(['name' => 'Cabinet']);
});

function activeSessionsInsert(string $id, User $user, string $agent = 'Mozilla/5.0 (Windows NT 10.0; Win64) Gecko/20100101 Firefox/140.0'): ActiveSession
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '198.51.100.7',
        'user_agent' => $agent,
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    return ActiveSession::query()->findOrFail($id);
}

it('lists all sessions for the owner', function () {
    $this->actingAs($this->owner);
    $mine = activeSessionsInsert('session-proprietaire-autre', $this->owner);
    $theirs = activeSessionsInsert('session-comptable', $this->accountant);

    $this->get(ActiveSessions::getUrl())->assertOk()->assertSee('Sessions actives');

    Livewire::test(ActiveSessions::class)
        ->assertCanSeeTableRecords([$mine, $theirs]);
});

it('shows the accountant only their own sessions', function () {
    $this->actingAs($this->accountant);
    $mine = activeSessionsInsert('session-comptable', $this->accountant);
    $owners = activeSessionsInsert('session-proprietaire', $this->owner);

    Livewire::test(ActiveSessions::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$owners]);
});

it('revokes a session after the password and logs it', function () {
    $this->actingAs($this->owner);
    $session = activeSessionsInsert('session-comptable', $this->accountant);
    $rememberToken = $this->accountant->fresh()->remember_token;

    Livewire::test(ActiveSessions::class)
        ->callAction(TestAction::make('revoke')->table($session), ['current_password' => 'password'])
        ->assertHasNoFormErrors();

    expect(ActiveSession::query()->find('session-comptable'))->toBeNull()
        ->and($this->accountant->fresh()->remember_token)->not->toBe($rememberToken);

    $activity = Activity::query()->where('log_name', 'security')->latest('id')->first();
    expect($activity?->description)->toBe('Session révoquée')
        ->and($activity?->properties['utilisateur'] ?? null)->toBe($this->accountant->email);
});

it('revokes nothing without the correct password', function () {
    $this->actingAs($this->owner);
    $session = activeSessionsInsert('session-comptable', $this->accountant);

    Livewire::test(ActiveSessions::class)
        ->callAction(TestAction::make('revoke')->table($session), ['current_password' => 'mauvais'])
        ->assertHasFormErrors(['current_password']);

    expect(ActiveSession::query()->find('session-comptable'))->not->toBeNull();
});

it('does not offer to revoke the current session', function () {
    $this->actingAs($this->owner);
    $current = activeSessionsInsert(session()->getId(), $this->owner);

    Livewire::test(ActiveSessions::class)
        ->assertActionHidden(TestAction::make('revoke')->table($current));
});

it('closes the user\'s other sessions, not those of other users', function () {
    $this->actingAs($this->owner);
    activeSessionsInsert(session()->getId(), $this->owner);
    activeSessionsInsert('session-proprietaire-telephone', $this->owner);
    activeSessionsInsert('session-comptable', $this->accountant);

    Livewire::test(ActiveSessions::class)
        ->callAction(TestAction::make('logoutOtherSessions')->table(), ['current_password' => 'password'])
        ->assertHasNoFormErrors();

    expect(ActiveSession::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([session()->getId(), 'session-comptable'])->sort()->values()->all());
});

it('summarizes the browser and the system', function (string $agent, string $label) {
    expect(UserAgentLabel::summarize($agent))->toBe($label);
})->with([
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36 Edg/141.0', 'Edge · Windows'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Gecko/20100101 Firefox/140.0', 'Firefox · Windows'],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', 'Safari · macOS'],
    ['Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Mobile Safari/537.36', 'Chrome · Android'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile Safari/604.1', 'Safari · iOS'],
    ['', 'Navigateur inconnu'],
]);
