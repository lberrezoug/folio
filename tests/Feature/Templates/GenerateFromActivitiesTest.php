<?php

use App\Filament\Actions\GenerateFromActivitiesAction;
use App\Filament\Resources\Missions\Pages\ListMissions;
use App\Filament\Resources\Templates\Pages\ListTemplates;
use App\Models\Company;
use App\Models\Template;
use App\Models\User;
use App\Settings\MissionSettings;
use App\Templates\KitImporter;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

it('offers French by default, plus the languages chosen for clients', function () {
    expect(GenerateFromActivitiesAction::defaultLocales())->toBe(['fr']);

    Company::factory()->create(['locale' => 'en']);

    expect(GenerateFromActivitiesAction::defaultLocales())->toBe(['fr', 'en']);
});

it('creates the missing kit templates in the chosen languages and touches nothing else', function () {
    Template::factory()->create(['key' => 'cgp', 'locale' => 'fr', 'type' => 'document', 'body' => '<p>Mes conditions</p>']);

    Livewire::test(ListTemplates::class)
        ->callAction('generateFromActivities', ['locales' => ['fr', 'en'], 'replace' => []])
        ->assertHasNoActionErrors();

    expect(Template::where('locale', 'fr')->count())->toBe(22)
        ->and(Template::where('locale', 'en')->count())->toBe(22)
        ->and(Template::where('key', 'cgp')->where('locale', 'fr')->value('body'))->toBe('<p>Mes conditions</p>');
});

it('replaces a different template only when ticked, keeping its history', function () {
    app(KitImporter::class)->import('fr', ['cgp']);
    $cgp = Template::where('key', 'cgp')->where('locale', 'fr')->firstOrFail();
    $cgp->update(['body' => '<p>Ancienne version</p>']);

    expect(collect(app(KitImporter::class)->plan(['fr'], ['cgp']))->first()['status'])->toBe('different');

    Livewire::test(ListTemplates::class)
        ->callAction('generateFromActivities', ['locales' => ['fr'], 'replace' => ['cgp|fr']])
        ->assertHasNoActionErrors();

    $cgp->refresh();

    expect($cgp->body)->not->toBe('<p>Ancienne version</p>')
        ->and($cgp->versions()->count())->toBeGreaterThanOrEqual(2)
        ->and(collect(app(KitImporter::class)->plan(['fr'], ['cgp']))->first()['status'])->toBe('same');
});

it('limits the Missions page to the mission templates', function () {
    Livewire::test(ListMissions::class)
        ->callAction('generateFromActivities', ['locales' => ['fr'], 'replace' => [], 'checklists' => false]);

    expect(Template::pluck('key')->sort()->values()->all())->toBe(['avancement-hebdo', 'cloture-mission', 'fiche-lancement', 'note-livraison', 'pv-reception', 'rapport-intervention', 'releve-temps']);
});

it('replaces the mission checklists only on request', function () {
    $settings = app(MissionSettings::class);
    $settings->closing_checklist = ['Ma liste'];
    $settings->save();

    Livewire::test(ListMissions::class)
        ->callAction('generateFromActivities', ['locales' => ['fr'], 'replace' => [], 'checklists' => false]);

    expect(app(MissionSettings::class)->refresh()->closing_checklist)->toBe(['Ma liste']);

    Livewire::test(ListMissions::class)
        ->callAction('generateFromActivities', ['locales' => ['fr'], 'replace' => [], 'checklists' => true]);

    expect(app(MissionSettings::class)->refresh()->closing_checklist)->toBe(app(KitImporter::class)->checklists('fr')['closing']);
});

it('is not offered to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    expect(GenerateFromActivitiesAction::make('templates')->isVisible())->toBeFalse();
});

it('ships the same checklists in every kit language', function () {
    $kit = app(KitImporter::class);

    foreach ($kit->locales() as $locale) {
        expect(array_map('count', $kit->checklists($locale)))->toBe(array_map('count', $kit->checklists('fr')));
    }
});
