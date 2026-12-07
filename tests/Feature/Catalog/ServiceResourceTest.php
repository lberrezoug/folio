<?php

use App\Enums\ServiceUnit;
use App\Filament\Resources\Services\Pages\ManageServices;
use App\Filament\Resources\Services\ServiceResource;
use App\Models\Service;
use App\Models\User;
use Brick\Math\BigDecimal;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('lists the catalogue to the owner', function () {
    $user = User::factory()->withAppAuthentication()->create();
    Service::factory()->create(['name' => 'Diagnostic du SI']);

    $this->actingAs($user)->get(ServiceResource::getUrl())
        ->assertOk()
        ->assertSee('Diagnostic du SI');
});

it('creates a service with an exact price', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageServices::class)
        ->callAction(CreateAction::class, [
            'name' => 'Journée de conseil',
            'description' => 'Conseil sur site ou à distance',
            'unit' => ServiceUnit::Day->value,
            'unit_price' => '83300.50',
            'is_active' => true,
        ])
        ->assertHasNoFormErrors();

    $service = Service::query()->sole();

    expect($service->unit)->toBe(ServiceUnit::Day)
        ->and($service->unit_price)->toBeInstanceOf(BigDecimal::class)
        ->and((string) $service->unit_price)->toBe('83300.50')
        ->and($service->is_active)->toBeTrue();
});

it('refuses a negative price, one with more than two decimals or a non-numeric one', function (string $price) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageServices::class)
        ->callAction(CreateAction::class, [
            'name' => 'Audit',
            'unit' => ServiceUnit::Flat->value,
            'unit_price' => $price,
        ])
        ->assertHasFormErrors(['unit_price']);
})->with(['-1', '10.555', 'abc']);

it('hides inactive services from the active scope', function () {
    Service::factory()->create(['name' => 'Active']);
    Service::factory()->inactive()->create(['name' => 'Ancienne']);

    expect(Service::query()->active()->pluck('name')->all())->toBe(['Active']);
});

it('closes the catalogue to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    $this->get(ServiceResource::getUrl())->assertForbidden();
});
