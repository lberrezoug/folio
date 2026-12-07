<?php

use App\Filament\Pages\Auth\Login;
use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Auth\DeviceRecognizer;
use App\Support\Auth\LoginLockout;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Login as LoginEvent;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Mail::fake();
});

function loginAlertsFireLogin(User $user, ?string $deviceCookie = null): void
{
    if ($deviceCookie !== null) {
        request()->cookies->set(DeviceRecognizer::COOKIE, $deviceCookie);
    }

    request()->server->set('REMOTE_ADDR', '198.51.100.20');
    request()->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Firefox/140.0');

    event(new LoginEvent('web', $user, false));
}

function loginAlertsQueuedDeviceToken(): string
{
    $cookie = Cookie::queued(DeviceRecognizer::COOKIE);

    expect($cookie)->not->toBeNull();

    return (string) $cookie->getValue();
}

it('alerts the user when logging in from an unknown device', function () {
    $user = User::factory()->create(['email' => 'karim@example.dz']);

    loginAlertsFireLogin($user);

    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo('karim@example.dz')
        && $mail->subject === 'Folio : connexion depuis un nouvel appareil'
        && str_contains(implode("\n", $mail->lines), '198.51.100.20')
        && str_contains(implode("\n", $mail->lines), 'Firefox'));

    $device = UserDevice::query()->sole();

    expect($device->user_id)->toBe($user->id)
        ->and($device->ip_address)->toBe('198.51.100.20')
        ->and($device->token_hash)->toBe(hash('sha256', loginAlertsQueuedDeviceToken()));
});

it('keeps a forged browser name on one line in the alert', function () {
    $user = User::factory()->create(['email' => 'karim@example.dz']);
    request()->headers->set('User-Agent', "Firefox\r\nIP : 10.0.0.1\u{0007}");
    request()->server->set('REMOTE_ADDR', '198.51.100.20');

    event(new LoginEvent('web', $user, false));

    Mail::assertQueued(SecurityAlertMail::class, function (SecurityAlertMail $mail): bool {
        $line = collect($mail->lines)->first(fn (string $line): bool => str_contains($line, 'Firefox'));

        return $line !== null && preg_match('/\p{C}/u', $line) === 0;
    });
});

it('does not alert a second time from the same device', function () {
    $user = User::factory()->create();
    loginAlertsFireLogin($user);
    $token = loginAlertsQueuedDeviceToken();
    Mail::fake();

    loginAlertsFireLogin($user, $token);

    Mail::assertNothingQueued();
    expect(UserDevice::query()->count())->toBe(1);
});

it('does not recognize another account\'s device token', function () {
    $owner = User::factory()->create();
    $accountant = User::factory()->accountant()->create();
    loginAlertsFireLogin($owner);
    $token = loginAlertsQueuedDeviceToken();
    Mail::fake();

    loginAlertsFireLogin($accountant, $token);

    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo($accountant->email));
});

it('also warns the owner when the accountant logs in from a new device', function () {
    $owner = User::factory()->create(['email' => 'karim@example.dz']);
    $accountant = User::factory()->accountant()->create(['email' => 'compta@cabinet.dz']);

    loginAlertsFireLogin($accountant);

    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo('compta@cabinet.dz'));
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo('karim@example.dz'));
    expect($owner->devices()->count())->toBe(0);
});

it('sets a long-lived HttpOnly device cookie', function () {
    loginAlertsFireLogin(User::factory()->create());

    $cookie = Cookie::queued(DeviceRecognizer::COOKIE);

    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp())
        ->and(strlen((string) $cookie->getValue()))->toBeGreaterThanOrEqual(40);
});

it('alerts the owner at each lockout tier after repeated failures', function () {
    $owner = User::factory()->withAppAuthentication()->create(['email' => 'karim@example.dz']);

    foreach (range(1, LoginLockout::FAILURES_PER_STEP - 1) as $attempt) {
        Livewire::test(Login::class)
            ->fillForm(['email' => 'intrus@example.dz', 'password' => 'mauvais'])
            ->call('authenticate');
    }

    Mail::assertNothingQueued();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'intrus@example.dz', 'password' => 'mauvais'])
        ->call('authenticate');

    Mail::assertQueued(SecurityAlertMail::class, 1);
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail) => $mail->hasTo('karim@example.dz')
        && $mail->subject === 'Folio : échecs de connexion répétés'
        && str_contains(implode("\n", $mail->lines), 'intrus@example.dz')
        && str_contains(implode("\n", $mail->lines), '1 min'));

    expect(UserDevice::query()->count())->toBe(0)
        ->and($owner->fresh())->not->toBeNull();
});

it('caps failure alerts per hour, across all addresses', function () {
    User::factory()->withAppAuthentication()->create();

    foreach (range(1, Login::MAX_FAILURE_ALERTS_PER_HOUR) as $hit) {
        RateLimiter::hit(Login::FAILURE_ALERTS_LIMITER_KEY, 3600);
    }

    foreach (range(1, LoginLockout::FAILURES_PER_STEP) as $attempt) {
        Livewire::test(Login::class)
            ->fillForm(['email' => 'intrus@example.dz', 'password' => 'mauvais'])
            ->call('authenticate');
    }

    Mail::assertNothingQueued();
});

it('no longer offers "Se souvenir de moi": a revoked session must not reopen by itself', function () {
    Livewire::test(Login::class)->assertFormFieldDoesNotExist('remember');
});
