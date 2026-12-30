<?php

use App\Enums\ApiAbility;
use App\Filament\Pages\Settings\ApiPage;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Mail\SecurityAlertMail;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\User;
use App\Settings\ApiSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    Mail::fake();
    Filament::setCurrentPanel('app');
    $this->owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($this->owner);
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

/** @return array<string, mixed> */
function apiPageForm(array $overrides = []): array
{
    return [
        'name' => 'Other program',
        'abilities' => [ApiAbility::Companies->value],
        'days' => 90,
        'allowed_ips' => "203.0.113.7\n2001:db8::/32",
        'current_password' => 'password',
        ...$overrides,
    ];
}

it('is for the owner only', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->withAppAuthentication()->create());

    $this->get(ApiPage::getUrl())->assertForbidden();
})->with(['accountant', 'readOnlyAdmin', 'sales']);

it('turns the API on only with the password, and off without it', function () {
    Livewire::test(ApiPage::class)->callAction('enable', ['current_password' => 'wrong'])->assertHasActionErrors(['current_password']);
    expect(app(ApiSettings::class)->refresh()->enabled)->toBeFalse();

    Livewire::test(ApiPage::class)->callAction('enable', ['current_password' => 'password'])->assertHasNoActionErrors();
    expect(app(ApiSettings::class)->refresh()->enabled)->toBeTrue();

    Livewire::test(ApiPage::class)->callAction('disable');
    expect(app(ApiSettings::class)->refresh()->enabled)->toBeFalse()
        ->and(Activity::query()->whereIn('event', ['api enabled', 'api disabled'])->count())->toBe(2);
});

it('creates a token only with the password, shows it once and tells every owner', function () {
    $other = User::factory()->create();

    Livewire::test(ApiPage::class)->callAction('createToken', apiPageForm(['current_password' => 'wrong']))
        ->assertHasActionErrors(['current_password']);
    expect(ApiToken::query()->count())->toBe(0);

    $page = Livewire::test(ApiPage::class)->callAction('createToken', apiPageForm())->assertHasNoActionErrors();
    $token = ApiToken::query()->sole();
    $plain = $page->get('newToken');

    expect(hash('sha256', $plain))->toBe($token->token_hash)
        ->and($token->abilities)->toBe(['companies:read'])
        ->and($token->allowed_ips)->toBe(['203.0.113.7', '2001:db8::/32'])
        ->and((int) round(now()->diffInDays($token->expires_at)))->toBe(90);
    $page->assertSee($plain);
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => $mail->hasTo($other->email)
        && ! str_contains(implode(' ', $mail->lines), $plain));

    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => $mail->hasTo($this->owner->email));

    Livewire::test(ApiPage::class)->assertDontSee($plain)->assertSee('Other program');
});

it('proposes 90 days and the companies permission only', function () {
    Livewire::test(ApiPage::class)->mountAction('createToken')
        ->assertActionDataSet(['days' => 90, 'abilities' => [ApiAbility::Companies]]);
});

it('explains the write permission and mentions it in the alert', function () {
    Livewire::test(ApiPage::class)->mountAction('createToken')->assertMountedActionModalSee(__('api.abilities_help.drafts_write'));

    Livewire::test(ApiPage::class)->callAction('createToken', apiPageForm(['abilities' => ['drafts:write']]))->assertHasNoActionErrors();
    Livewire::test(ApiPage::class)->callAction('createToken', apiPageForm())->assertHasNoActionErrors();

    $writes = fn (SecurityAlertMail $mail): bool => in_array(__('api.alert.writes', ['permissions' => __('api.abilities.drafts')]), $mail->lines, true);
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => $writes($mail));
    Mail::assertQueued(SecurityAlertMail::class, fn (SecurityAlertMail $mail): bool => ! $writes($mail));
});

it('refuses an invalid form', function (array $overrides, string $field) {
    Livewire::test(ApiPage::class)->callAction('createToken', apiPageForm($overrides))->assertHasActionErrors([$field]);
    expect(ApiToken::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'name on two lines' => [['name' => "a\nb"], 'name'],
    'no permission' => [['abilities' => []], 'abilities'],
    'unknown permission' => [['abilities' => ['everything:write']], 'abilities.0'],
    'free expiry' => [['days' => 4000], 'days'],
    'not an address' => [['allowed_ips' => 'office'], 'allowed_ips'],
    'everyone as a range' => [['allowed_ips' => '0.0.0.0/0'], 'allowed_ips'],
]);

it('revokes a token', function () {
    apiEnable();
    [$token, $plain] = apiToken(owner: $this->owner);

    Livewire::test(ApiPage::class)->callAction('revoke', arguments: ['token' => $token->id]);

    expect($token->fresh()->revoked_at)->not->toBeNull();
    auth()->logout();
    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
});

it('lets the owner alone choose what a company shares', function () {
    $company = Company::factory()->create();

    Livewire::test(EditCompany::class, ['record' => $company->id])
        ->assertFormFieldVisible('api_sharing')
        ->fillForm(['api_sharing' => 'always'])->call('save')->assertHasNoFormErrors();
    expect($company->fresh()->isSharedByApi())->toBeTrue();

    $this->actingAs(User::factory()->sales()->withAppAuthentication()->create());
    Livewire::test(EditCompany::class, ['record' => $company->id])
        ->assertFormFieldHidden('api_sharing')
        ->set('data.api_sharing', 'never')->call('save');
    expect($company->fresh()->api_sharing->value)->toBe('always');
});
