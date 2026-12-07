<?php

use App\Actions\Users\UserAdministration;
use App\Enums\Role;
use App\Filament\Pages\Auth\EditProfile;
use App\Mail\SecurityAlertMail;
use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Locales;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('shows the panel in the language of the signed-in user, French by default', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $this->get('/app')->assertOk()->assertSee('lang="fr"', false)->assertSee('dir="ltr"', false);

    $this->actingAs(User::factory()->withAppAuthentication()->create(['locale' => 'en']));
    $this->get('/app')->assertOk()->assertSee('lang="en"', false)->assertSee('Settings');
});

it('declares the writing direction Filament uses for every language', function (string $locale) {
    app()->setLocale($locale);

    expect(__('filament-panels::layout.direction'))->toBe(Locales::direction($locale));
})->with(fn (): array => ['fr', 'en']);

it('falls back to the default language for an unknown stored language', function () {
    expect(Locales::resolve('xx'))->toBe('fr')
        ->and(Locales::resolve(null))->toBe('fr')
        ->and((new User(['locale' => 'xx']))->preferredLocale())->toBe('fr');
});

it('lets a user choose the interface language in the profile, and refuses an unknown one', function () {
    $user = User::factory()->withAppAuthentication()->create();
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm(['locale' => 'en'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->locale)->toBe('en');

    Livewire::test(EditProfile::class)
        ->fillForm(['locale' => 'xx'])
        ->call('save')
        ->assertHasFormErrors(['locale']);
});

it('sends the invitation in the chosen language and gives it to the new account', function () {
    Mail::fake();
    $owner = User::factory()->withAppAuthentication()->create();

    $issued = app(UserAdministration::class)->invite($owner, 'Sam Doe', 'sam@example.test', Role::Accountant, 'en');

    expect($issued->invitation->locale)->toBe('en');
    Mail::assertQueued(UserInvitationMail::class, fn (UserInvitationMail $mail): bool => $mail->locale === 'en');

    $token = str($issued->url)->after('/invitations/')->before('?')->toString();
    $user = app(UserAdministration::class)->accept($token, 'Un-Mot-De-Passe-Solide-42');

    expect($user->locale)->toBe('en')->and($user->preferredLocale())->toBe('en');
});

it('keeps the default language for an invitation without a valid language', function () {
    Mail::fake();
    $owner = User::factory()->withAppAuthentication()->create();

    $issued = app(UserAdministration::class)->invite($owner, 'Sam Doe', 'sam2@example.test', Role::Accountant, 'xx');

    expect($issued->invitation->locale)->toBe('fr')
        ->and(UserInvitation::query()->latest('id')->value('locale'))->toBe('fr');
});

it('writes owner alerts in the language of each recipient, not of the author', function () {
    Mail::fake();
    $author = User::factory()->withAppAuthentication()->create(['locale' => 'fr']);
    $english = User::factory()->withAppAuthentication()->create(['locale' => 'en']);
    $french = User::factory()->withAppAuthentication()->create(['locale' => null]);

    app(UserAdministration::class)->invite($author, 'Sam Doe', 'sam3@example.test', Role::Accountant, 'fr');

    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => $mail->hasTo($english->email)
        && $mail->subject === trans('mail.owner_alert.invitation_sent_subject', [], 'en'));
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => $mail->hasTo($french->email)
        && $mail->subject === trans('mail.owner_alert.invitation_sent_subject', [], 'fr'));
    expect(app()->getLocale())->toBe('fr');
});

it('switches the date language inside Locales::run and restores it afterwards', function () {
    Carbon::setLocale('fr');

    $inside = Locales::run('en', fn (): string => CarbonImmutable::getLocale());

    expect($inside)->toBe('en')
        ->and(Carbon::getLocale())->toBe('fr')
        ->and(CarbonImmutable::getLocale())->toBe('fr');
});
