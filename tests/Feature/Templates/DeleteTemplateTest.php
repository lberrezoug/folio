<?php

use App\Filament\Resources\Templates\Pages\EditTemplate;
use App\Filament\Resources\Templates\Pages\ListTemplates;
use App\Models\Document;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function deleteTemplateActingAs(string $state = 'owner'): void
{
    $factory = User::factory()->withAppAuthentication();
    test()->actingAs(($state === 'accountant' ? $factory->accountant() : $factory)->create());
}

it('deletes an unused template and its history from the list', function () {
    deleteTemplateActingAs();
    $template = Template::factory()->create(['key' => 'mon-modele']);
    TemplateVersion::query()->firstOrCreate(['template_id' => $template->id, 'version' => 1], ['body' => '<p>v1</p>']);

    Livewire::test(ListTemplates::class)
        ->callAction(TestAction::make('delete')->table($template))
        ->assertNotified();

    expect(Template::query()->whereKey($template->id)->exists())->toBeFalse()
        ->and(TemplateVersion::query()->where('template_id', $template->id)->count())->toBe(0);
});

it('deletes an unused template from its edit page', function () {
    deleteTemplateActingAs();
    $template = Template::factory()->create(['key' => 'mon-modele']);

    Livewire::test(EditTemplate::class, ['record' => $template->id])->callAction('delete');

    expect(Template::query()->whereKey($template->id)->exists())->toBeFalse();
});

it('refuses to delete a template a document was made from', function () {
    deleteTemplateActingAs();
    $template = Template::factory()->create();
    Document::factory()->create(['template_id' => $template->id]);

    Livewire::test(ListTemplates::class)
        ->callAction(TestAction::make('delete')->table($template))
        ->assertNotified(__('templates.delete.in_use'));

    expect(Template::query()->whereKey($template->id)->exists())->toBeTrue();
});

it('warns before deleting a template Folio uses by itself', function (string $key) {
    expect((new Template(['key' => $key]))->isUsedByFolio())->toBeTrue();
})->with(['envoi-devis', 'cgp', 'relance-1-j1', 'pv-reception', 'rapport-intervention', 'avancement-hebdo', 'rdv-compte-rendu', 'proposition-envoi', 'fiche-lancement', 'note-livraison', 'cloture-mission']);

it('does not warn for a template of the owner', function () {
    expect((new Template(['key' => 'mon-modele']))->isUsedByFolio())->toBeFalse();
});

it('does not let a read-only role delete a template', function () {
    deleteTemplateActingAs('accountant');
    $template = Template::factory()->create();

    expect(auth()->user()->can('delete', $template))->toBeFalse();
});
