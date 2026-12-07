<?php

use App\Filament\Pages\Settings\ManageDunning;
use App\Settings\DunningSettings;
use Livewire\Livewire;

beforeEach(function () {
    // The options of the "Template" field come from the templates imported from the kit.
    $this->artisan('folio:templates:import')->assertSuccessful();
});

it('offers the D+1, D+15, D+30 schedule by default', function () {
    $steps = app(DunningSettings::class)->sortedSteps();

    expect(array_column($steps, 'days'))->toBe([1, 15, 30])
        ->and(array_column($steps, 'channel'))->toBe(['email', 'email', 'letter']);
});

it('lets the owner change the schedule', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageDunning::class)
        ->fillForm(['steps' => [
            ['days' => 3, 'template_key' => 'relance-1-j1', 'channel' => 'email'],
            ['days' => 20, 'template_key' => 'relance-2-j15', 'channel' => 'email'],
        ]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(array_column(app(DunningSettings::class)->sortedSteps(), 'days'))->toBe([3, 20]);
});

it('refuses a zero or duplicate delay or an unknown channel', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageDunning::class)
        ->fillForm(['steps' => [
            ['days' => 0, 'template_key' => 'relance-1-j1', 'channel' => 'email'],
            ['days' => 0, 'template_key' => 'relance-1-j1', 'channel' => 'sms'],
        ]])
        ->call('save')
        ->assertHasFormErrors();
});

it('refuses a letter that uses an e-mail template', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageDunning::class)
        ->fillForm(['steps' => [['days' => 30, 'template_key' => 'relance-1-j1', 'channel' => 'letter']]])
        ->call('save')
        ->assertHasFormErrors();
});

it('refuses an e-mail that uses a document template', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageDunning::class)
        ->fillForm(['steps' => [['days' => 30, 'template_key' => 'mise-en-demeure', 'channel' => 'email']]])
        ->call('save')
        ->assertHasFormErrors();
});

it('accepts a letter with a document template', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageDunning::class)
        ->fillForm(['steps' => [['days' => 30, 'template_key' => 'mise-en-demeure', 'channel' => 'letter']]])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('is closed to the accountant', function () {
    $this->actingAs(missionOwner(accountant: true));

    expect(ManageDunning::canAccess())->toBeFalse();
});
