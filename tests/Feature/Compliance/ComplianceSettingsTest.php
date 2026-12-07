<?php

use App\Filament\Pages\Settings\ManageCompliance;
use App\Models\User;
use App\Settings\ComplianceSettings;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('keeps prospects for 3 years by default', function () {
    expect(app(ComplianceSettings::class)->prospect_retention_months)->toBe(36);
});

it('opens the page to the owner and refuses it to the accountant', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get(ManageCompliance::getUrl())->assertOk();

    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get(ManageCompliance::getUrl())->assertForbidden();
});

it('changes the retention period with the password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageCompliance::class)
        ->fillForm(['prospect_retention_months' => 24, 'current_password' => 'password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(ComplianceSettings::class)->prospect_retention_months)->toBe(24);
});

it('refuses the change without the right password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageCompliance::class)
        ->fillForm(['prospect_retention_months' => 24, 'current_password' => 'mauvais'])
        ->call('save')
        ->assertHasFormErrors(['current_password']);

    expect(app(ComplianceSettings::class)->prospect_retention_months)->toBe(36);
});

it('refuses a period out of bounds', function (mixed $months) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageCompliance::class)
        ->fillForm(['prospect_retention_months' => $months, 'current_password' => 'password'])
        ->call('save')
        ->assertHasFormErrors(['prospect_retention_months']);
})->with([0, 121, 'abc']);
