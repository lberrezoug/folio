<?php

use App\Filament\Pages\Settings\ManageMail;
use App\Filament\Widgets\MailNotConfigured;
use App\Mail\MailSettingsTestMessage;
use App\Models\User;
use App\Settings\MailSettings;
use App\Support\Mail\MailSettingsApplier;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

/**
 * @return array<string, mixed>
 */
function mailSettingsForm(array $overrides = []): array
{
    return [
        'host' => 'mail.example.dz',
        'port' => 587,
        'encryption' => 'tls',
        'username' => 'folio@example.dz',
        'password' => 'S3cret-smtp-pass',
        'from_address' => 'folio@example.dz',
        'from_name' => 'Folio',
        'current_password' => 'password',
        ...$overrides,
    ];
}

function mailSettingsConfigure(): void
{
    $settings = app(MailSettings::class);
    $settings->fill([
        'host' => 'mail.example.dz',
        'port' => 465,
        'encryption' => 'ssl',
        'username' => 'folio@example.dz',
        'password' => 'S3cret-smtp-pass',
        'from_address' => 'folio@example.dz',
        'from_name' => 'Folio',
    ])->save();
}

it('opens the E-mail page to the owner and refuses it to the accountant', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get(ManageMail::getUrl())->assertOk();

    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get(ManageMail::getUrl())->assertForbidden();
});

it('saves the SMTP account and encrypts the password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageMail::class)
        ->fillForm(mailSettingsForm())
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(MailSettings::class)->refresh();
    expect($settings->host)->toBe('mail.example.dz')
        ->and($settings->password)->toBe('S3cret-smtp-pass')
        ->and($settings->isConfigured())->toBeTrue();

    $raw = DB::table('settings')->where('group', 'mail')->where('name', 'password')->value('payload');
    expect((string) $raw)->not->toContain('S3cret-smtp-pass');
});

it('requires the login password to save', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageMail::class)
        ->fillForm(mailSettingsForm(['current_password' => 'mauvais']))
        ->call('save')
        ->assertHasFormErrors(['current_password']);

    expect(app(MailSettings::class)->refresh()->host)->toBeNull();
});

it('never shows the password again and keeps it if the field stays empty', function () {
    mailSettingsConfigure();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageMail::class)
        ->assertSchemaStateSet(['password' => null])
        ->assertDontSee('S3cret-smtp-pass')
        ->fillForm(mailSettingsForm(['password' => '', 'host' => 'smtp.autre.dz']))
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(MailSettings::class)->refresh();
    expect($settings->host)->toBe('smtp.autre.dz')
        ->and($settings->password)->toBe('S3cret-smtp-pass');
});

it('logs the change without the password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageMail::class)
        ->fillForm(mailSettingsForm())
        ->call('save')
        ->assertHasNoFormErrors();

    $activity = Activity::query()->where('log_name', 'settings')->sole();
    expect(json_encode($activity->properties))->not->toContain('S3cret-smtp-pass');
});

it('applies the entered SMTP account to outgoing mail', function () {
    mailSettingsConfigure();

    app(MailSettingsApplier::class)->apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('mail.example.dz')
        ->and(config('mail.mailers.smtp.port'))->toBe(465)
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps')
        ->and(config('mail.mailers.smtp.require_tls'))->toBeFalse()
        ->and(config('mail.mailers.smtp.username'))->toBe('folio@example.dz')
        ->and(config('mail.mailers.smtp.password'))->toBe('S3cret-smtp-pass')
        ->and(config('mail.from.address'))->toBe('folio@example.dz')
        ->and(config('mail.from.name'))->toBe('Folio');
});

it('requires STARTTLS: no cleartext sending if the server does not offer it', function () {
    mailSettingsConfigure();
    app(MailSettings::class)->fill(['port' => 587, 'encryption' => 'tls'])->save();

    app(MailSettingsApplier::class)->apply();

    expect(config('mail.mailers.smtp.scheme'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.require_tls'))->toBeTrue();
});

it('keeps the .env if the stored password can no longer be decrypted (APP_KEY changed)', function () {
    mailSettingsConfigure();
    DB::table('settings')->where('group', 'mail')->where('name', 'password')->update(['payload' => json_encode('not-a-valid-ciphertext')]);
    app()->forgetInstance(MailSettings::class);
    $before = config('mail');

    app(MailSettingsApplier::class)->apply();

    expect(config('mail'))->toBe($before);
});

it('restarts the sending processes after saving', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    expect(cache()->has('illuminate:queue:restart'))->toBeFalse();

    Livewire::test(ManageMail::class)
        ->fillForm(mailSettingsForm())
        ->call('save')
        ->assertHasNoFormErrors();

    expect(cache()->has('illuminate:queue:restart'))->toBeTrue();
});

it('refuses a line break in the server or sender name', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageMail::class)
        ->fillForm(mailSettingsForm(['host' => "mail.example.dz\n", 'from_name' => "Folio\r\nBcc: x@y.z"]))
        ->call('save')
        ->assertHasFormErrors(['host', 'from_name']);
});

it('keeps the .env configuration as long as nothing is entered', function () {
    $before = config('mail');

    app(MailSettingsApplier::class)->apply();

    expect(config('mail'))->toBe($before);
});

it('sends a test email to the owner', function () {
    Mail::fake();
    mailSettingsConfigure();
    $owner = User::factory()->withAppAuthentication()->create(['email' => 'moi@example.dz']);
    $this->actingAs($owner);

    Livewire::test(ManageMail::class)
        ->callAction(TestAction::make('sendTest'))
        ->assertNotified();

    Mail::assertSent(MailSettingsTestMessage::class, fn (MailSettingsTestMessage $mail): bool => $mail->hasTo('moi@example.dz'));
});

it('flags on the dashboard that email is not configured', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    expect(MailNotConfigured::canView())->toBeTrue();

    mailSettingsConfigure();
    expect(MailNotConfigured::canView())->toBeFalse();

    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    app(MailSettings::class)->fill(['host' => null])->save();
    expect(MailNotConfigured::canView())->toBeFalse();
});
