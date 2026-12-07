<?php

use App\Filament\Pages\Settings\ManageDocuments;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Filament\Pages\Settings\ManageTax;
use App\Models\User;
use App\Settings\DocumentSettings;
use App\Settings\IdentitySettings;
use App\Settings\TaxSettings;
use Brick\Math\BigDecimal;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('opens the settings pages to the owner', function (string $page) {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get($page::getUrl())
        ->assertOk();
})->with([ManageIdentity::class, ManageDocuments::class, ManageTax::class]);

it('refuses the settings pages to the accountant', function (string $page) {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get($page::getUrl())
        ->assertForbidden();
})->with([ManageIdentity::class, ManageDocuments::class, ManageTax::class]);

it('provides the sales kit defaults', function () {
    $documents = app(DocumentSettings::class);
    $tax = app(TaxSettings::class);

    expect($documents->invoice_prefix)->toBe('FAC')
        ->and($documents->quote_prefix)->toBe('DEV')
        ->and($documents->quote_validity_days)->toBe(30)
        ->and($documents->deposit_percent)->toBe(40)
        ->and($tax->annualRevenueCeiling()->isEqualTo(BigDecimal::of('5000000')))->toBeTrue()
        ->and($tax->ifuRate()->isEqualTo(BigDecimal::of('0.5')))->toBeTrue()
        ->and($tax->ifuMinimum()->isEqualTo(BigDecimal::of('10000')))->toBeTrue();
});

it('saves the identity and encrypts the NIF and RIB', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm([
            'first_name' => 'Karim',
            'last_name' => 'Benali',
            'email' => 'contact@example.dz',
            'nif' => '123456789012345',
            'rib' => '00799999000123456789',
            'primary_color' => '#112233',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(IdentitySettings::class)->refresh();
    expect($settings->nif)->toBe('123456789012345')
        ->and($settings->rib)->toBe('00799999000123456789');

    $raw = DB::table('settings')->where('group', 'identity')->whereIn('name', ['nif', 'rib'])->pluck('payload');
    expect($raw->implode(' '))->not->toContain('123456789012345')
        ->not->toContain('00799999000123456789');
});

it('logs the settings change without the values', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['rib' => '00799999000123456789'])
        ->call('save')
        ->assertHasNoFormErrors();

    $activity = Activity::query()->where('log_name', 'settings')->sole();

    expect($activity->properties->get('champs'))->toBe(['rib'])
        ->and(json_encode($activity->getAttributes()))->not->toContain('00799999000123456789');
});

it('refuses a malformed RIB or NIF', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['nif' => '12AB', 'rib' => '123'])
        ->call('save')
        ->assertHasFormErrors(['nif' => 'regex', 'rib' => 'regex']);
});

it('accepts a PNG logo on the private disk and refuses a PDF', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])
        ->call('save')
        ->assertHasFormErrors(['logo_path']);

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->image('logo.png', 200, 80)])
        ->call('save')
        ->assertHasNoFormErrors();

    $path = app(IdentitySettings::class)->refresh()->logo_path;
    expect($path)->toMatch('#^branding/[0-9a-f-]{36}\.png$#');
    Storage::disk('local')->assertExists($path);
});

it('accepts an SVG logo and sanitizes it on disk', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><script>alert(1)</script><rect width="40" height="40" fill="#14213D"/></svg>';

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->createWithContent('logo.svg', $svg)])
        ->call('save')
        ->assertHasNoFormErrors();

    $path = app(IdentitySettings::class)->refresh()->logo_path;
    expect($path)->toMatch('#^branding/[0-9a-f-]{36}\.svg$#')
        ->and(Storage::disk('local')->get($path))->toContain('<rect')->not->toContain('script');
});

it('refuses a fake SVG and keeps neither the file nor the setting', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect></svg')])
        ->call('save')
        ->assertNotified('Logo SVG refusé');

    expect(app(IdentitySettings::class)->refresh()->logo_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('branding'))->toBe([]);
});

it('deletes the removed logo from the disk', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_path' => UploadedFile::fake()->image('a.png')])
        ->call('save');
    $logo = app(IdentitySettings::class)->refresh()->logo_path;
    Storage::disk('local')->assertExists($logo);

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_path' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(IdentitySettings::class)->refresh()->logo_path)->toBeNull();
    Storage::disk('local')->assertMissing($logo);
});

it('refuses an invalid prefix', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageDocuments::class)
        ->fillForm(['invoice_prefix' => 'fac-1'])
        ->call('save')
        ->assertHasFormErrors(['invoice_prefix' => 'regex']);
});

it('saves fiscal amounts as exact decimal strings', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageTax::class)
        ->fillForm(['annual_revenue_ceiling' => '6000000.50', 'ifu_rate' => '0.75', 'ifu_minimum' => '12000'])
        ->call('save')
        ->assertHasNoFormErrors();

    $tax = app(TaxSettings::class)->refresh();
    expect($tax->annual_revenue_ceiling)->toBe('6000000.50')
        ->and($tax->ifuRate()->isEqualTo(BigDecimal::of('0.75')))->toBeTrue();
});

it('refuses a negative or non-numeric ceiling', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageTax::class)
        ->fillForm(['annual_revenue_ceiling' => '-5', 'ifu_rate' => 'abc'])
        ->call('save')
        ->assertHasFormErrors(['annual_revenue_ceiling', 'ifu_rate']);
});

it('saves the dark mode logo and deletes it from the disk when removed', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_dark_path' => UploadedFile::fake()->image('clair.png', 200, 80)])
        ->call('save')
        ->assertHasNoFormErrors();

    $first = app(IdentitySettings::class)->refresh()->logo_dark_path;
    expect($first)->toMatch('#^branding/[0-9a-f-]{36}\.png$#');
    Storage::disk('local')->assertExists($first);

    Livewire::test(ManageIdentity::class)
        ->fillForm(['logo_dark_path' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(IdentitySettings::class)->refresh()->logo_dark_path)->toBeNull();
    Storage::disk('local')->assertMissing($first);
});

it('stores a favicon privately, refuses a PDF and deletes a replaced favicon', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageIdentity::class)
        ->fillForm(['favicon_path' => UploadedFile::fake()->create('icon.pdf', 10, 'application/pdf')])
        ->call('save')
        ->assertHasFormErrors(['favicon_path']);

    Livewire::test(ManageIdentity::class)
        ->fillForm(['favicon_path' => UploadedFile::fake()->image('icon.png', 512, 512)])
        ->call('save')
        ->assertHasNoFormErrors();
    $first = app(IdentitySettings::class)->refresh()->favicon_path;
    expect($first)->toMatch('#^branding/[0-9a-f-]{36}\.png$#');

    // As in the browser: the existing file is removed from the field before the new one is dropped.
    Livewire::test(ManageIdentity::class)
        ->set('data.favicon_path', [])
        ->fillForm(['favicon_path' => UploadedFile::fake()->image('icon2.png', 512, 512)])
        ->call('save')
        ->assertHasNoFormErrors();

    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists(app(IdentitySettings::class)->refresh()->favicon_path);
});
