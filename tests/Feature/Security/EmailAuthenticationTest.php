<?php

use App\Filament\Pages\Auth\Login;
use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Settings\MailSettings;
use App\Support\Auth\FolioEmailAuthentication;
use App\Support\Locales;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Cache::flush();
});

function startEmailLogin(User $user): array
{
    $page = Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate');

    $notification = Notification::sent($user, LoginCodeNotification::class)->last();

    return [$page, $notification?->code];
}

function submitEmailCode(Testable $page, string $code): Testable
{
    return $page->set('data.multiFactor.provider', 'email_code')
        ->set('data.multiFactor.email_code.code', $code)
        ->call('authenticate');
}

it('knows whether a second factor is set up, by app or by e-mail', function () {
    expect(User::factory()->make()->hasMfa())->toBeFalse()
        ->and(User::factory()->withAppAuthentication()->make()->hasMfa())->toBeTrue()
        ->and(User::factory()->withEmailAuthentication()->make()->hasMfa())->toBeTrue();
});

it('lets a user with only the e-mail method through the routes that require a configured second factor', function () {
    $this->actingAs(User::factory()->withEmailAuthentication()->create());

    expect($this->get('/aide/captures/inexistant')->getStatusCode())->not->toBe(403);

    $this->actingAs(User::factory()->withAppAuthentication()->create());

    expect($this->get('/aide/captures/inexistant')->getStatusCode())->not->toBe(403);
});

it('keeps those routes closed to a user without any second factor', function () {
    $this->actingAs(User::factory()->create());

    expect($this->get('/aide/captures/inexistant')->getStatusCode())->toBe(403);
});

it('signs in with the e-mail code, in a mail that does not carry the code in its subject', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();

    [$page, $code] = startEmailLogin($user);

    expect($code)->toMatch('/^\d{6}$/');
    $this->assertGuest();

    submitEmailCode($page, $code)->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);

    $mail = Notification::sent($user, LoginCodeNotification::class)->last();
    expect($mail->toMail($user)->subject)->not->toContain($code)
        ->and($mail->codeExpiryMinutes)->toBe(10);
});

it('refuses a wrong code', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();

    [$page] = startEmailLogin($user);
    submitEmailCode($page, '000000');

    $this->assertGuest();
});

it('uses a code only once', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();

    [$page, $code] = startEmailLogin($user);
    submitEmailCode($page, $code);
    auth()->logout();

    [$again] = startEmailLogin($user);
    submitEmailCode($again, $code);

    $this->assertGuest();
});

it('destroys the code after five wrong tries, even if the right one comes next', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();
    $provider = FolioEmailAuthentication::make();

    [, $code] = startEmailLogin($user);

    foreach (range(1, FolioEmailAuthentication::MAX_WRONG_CODES) as $i) {
        expect($provider->verifyCode('00000'.$i, $user))->toBeFalse();
    }

    expect($provider->verifyCode($code, $user))->toBeFalse();
});

it('accepts the right code before the limit and clears the count', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();
    $provider = FolioEmailAuthentication::make();

    [, $code] = startEmailLogin($user);
    $provider->verifyCode('111111', $user);
    $provider->verifyCode('222222', $user);

    expect($provider->verifyCode($code, $user))->toBeTrue()
        ->and(Cache::get('folio:email-code-attempts:'.$user->id))->toBeNull();
});

it('expires the code after ten minutes', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();

    [, $code] = startEmailLogin($user);
    $this->travel(11)->minutes();

    expect(FolioEmailAuthentication::make()->verifyCode($code, $user))->toBeFalse();
});

it('does not turn a mail failure into an error page', function () {
    $user = User::factory()->withEmailAuthentication()->create();
    Notification::shouldReceive('send')->andThrow(new RuntimeException('smtp down'));

    expect(FolioEmailAuthentication::make()->sendCode($user))->toBeFalse();
});

it('logs and tells the account when the e-mail method is turned on or off, without any code', function () {
    Mail::fake();
    $user = User::factory()->withAppAuthentication()->create();

    $user->toggleEmailAuthentication(true);
    $user->toggleEmailAuthentication(true);
    $user->toggleEmailAuthentication(false);

    $descriptions = Activity::query()->where('log_name', 'security')->orderBy('id')->pluck('description')->all();

    expect($descriptions)->toBe(['Code par e-mail activé', 'Code par e-mail désactivé']);
    Mail::assertQueued(SecurityAlertMail::class, 2);
});

it('writes the code mail in the language of the account', function (string $locale, string $subject) {
    $user = User::factory()->create(['locale' => $locale]);

    $mail = Locales::run($user->preferredLocale(), fn () => (new LoginCodeNotification('123456', 10))->toMail($user));

    expect($mail->subject)->toBe($subject);
})->with([['en', 'Folio: your sign-in code'], ['fr', 'Folio : votre code de connexion']]);

it('offers to turn the e-mail method on only when the mail server is configured', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $setUp = fn () => collect(FolioEmailAuthentication::make()->getActions())->first(fn ($a) => $a->getName() === 'setUpEmailAuthentication');

    $settings = app(MailSettings::class);
    $settings->host = '';
    $settings->save();
    expect($setUp()->isVisible())->toBeFalse();

    $settings->host = 'smtp.example.com';
    $settings->from_address = 'folio@example.com';
    $settings->save();
    expect($setUp()->isVisible())->toBeTrue();
});

it('counts the tries per session: someone with the password cannot burn the real user\'s tries', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();
    $provider = FolioEmailAuthentication::make();

    [, $code] = startEmailLogin($user);

    // Another session of the same account spends its tries in vain.
    session()->setId(str_repeat('a', 40));
    foreach (range(1, FolioEmailAuthentication::MAX_WRONG_CODES + 2) as $i) {
        $provider->verifyCode('99999'.$i, $user);
    }

    // The real session is untouched.
    session()->setId(str_repeat('b', 40));
    [, $realCode] = startEmailLogin($user);

    expect($provider->verifyCode($realCode, $user))->toBeTrue();
});

it('counts every try before checking it, so the sixth try is refused even with the right code', function () {
    Notification::fake();
    $user = User::factory()->withEmailAuthentication()->create();
    $provider = FolioEmailAuthentication::make();

    [, $code] = startEmailLogin($user);
    foreach (range(1, FolioEmailAuthentication::MAX_WRONG_CODES) as $i) {
        $provider->verifyCode('00000'.$i, $user);
    }

    expect($provider->verifyCode($code, $user))->toBeFalse();
});
