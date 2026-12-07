<?php

use App\Enums\ServiceUnit;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Services\Pages\ManageServices;
use App\Models\Company;
use App\Models\Service;
use App\Models\User;
use App\Settings\IdentitySettings;
use App\Support\Activities\ActivityCatalog;
use App\Support\Activities\ServiceSuggestions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

function serviceSuggestionsDeclare(string $main, array $secondary = []): void
{
    $settings = app(IdentitySettings::class);
    $settings->main_activity = $main;
    $settings->secondary_activities = $secondary;
    $settings->save();
}

it('suggests the services of the declared activities only, in every kit language', function () {
    $names = array_map(fn (array $item): string => $item['name']['fr'], app(ServiceSuggestions::class)->for(['072104']));

    expect($names)->toContain('Cession de droits d\'exploitation')
        ->not->toContain('Main-d\'œuvre');

    foreach (require resource_path('templates/kit/services.php') as $entry) {
        expect(array_keys($entry['name']))->toBe(['fr', 'en'])
            ->and(ServiceUnit::tryFrom($entry['unit']))->not->toBeNull()
            ->and(ActivityCatalog::scopeLabel($entry['scope']))->not->toBeNull();
    }
});

it('creates the ticked services without a price, inactive, with their English name', function () {
    serviceSuggestionsDeclare('072104');

    Livewire::test(ManageServices::class)
        ->callAction('generateFromActivities', ['services' => array_column(app(ServiceSuggestions::class)->for(['072104']), 'id')])
        ->assertHasNoActionErrors();

    $service = Service::query()->where('name', 'Cession de droits d\'exploitation')->firstOrFail();

    expect($service->is_active)->toBeFalse()
        ->and((string) $service->unit_price)->toBe('0.00')
        ->and($service->nameIn('en'))->toBe('Assignment of usage rights')
        ->and(app(ServiceSuggestions::class)->for(['072104']))->toBe([]);
});

it('writes the quote line in the client language', function () {
    $service = Service::factory()->create(['name' => 'Montage', 'unit' => ServiceUnit::Hour, 'translations' => ['en' => ['name' => 'Editing', 'description' => null]]]);
    $company = Company::factory()->create(['locale' => 'en']);
    $undo = Repeater::fake();

    Livewire::test(CreateQuote::class)
        ->fillForm(['company_id' => $company->id, 'lines' => [['service_id' => $service->id]]])
        ->assertSchemaStateSet(['lines.0.description' => 'Editing', 'lines.0.unit' => ServiceUnit::Hour]);

    $undo();
});

it('saves the English name of a service', function () {
    Livewire::test(ManageServices::class)
        ->callAction('create', ['name' => 'Séance photo', 'unit' => 'session', 'unit_price' => '15000', 'is_active' => true, 'translations' => ['en' => ['name' => 'Photo session', 'description' => '']]])
        ->assertHasNoActionErrors();

    expect(Service::query()->where('name', 'Séance photo')->firstOrFail()->nameIn('en'))->toBe('Photo session');
});

it('does not offer micro-import among the activities', function () {
    expect(ActivityCatalog::domains())->not->toContain('080000')
        ->and(collect(ActivityCatalog::search('import'))->flatten()->keys()->all())->not->toContain('080100');
});
