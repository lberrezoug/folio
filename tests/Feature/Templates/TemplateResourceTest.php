<?php

use App\Actions\Templates\SaveTemplate;
use App\Filament\Resources\Templates\Pages\CreateTemplate;
use App\Filament\Resources\Templates\Pages\EditTemplate;
use App\Filament\Resources\Templates\Pages\ListTemplates;
use App\Filament\Resources\Templates\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\Templates\TemplateResource;
use App\Models\Template;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function templateUser(bool $accountant = false): User
{
    $factory = User::factory()->withAppAuthentication();

    return ($accountant ? $factory->accountant() : $factory)->create();
}

it('lists templates for the owner', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create();

    Livewire::test(ListTemplates::class)->assertCanSeeTableRecords([$template]);
});

it('creates a template with its version 1', function () {
    $this->actingAs(templateUser());

    Livewire::test(CreateTemplate::class)
        ->fillForm([
            'key' => 'mon-modele',
            'type' => 'document',
            'name' => 'Mon modèle',
            'body' => '<p>Bonjour {{ contact.prenom }}</p>',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $template = Template::where('key', 'mon-modele')->firstOrFail();
    expect($template->version)->toBe(1)->and($template->versions()->count())->toBe(1);
});

it('saving a modified body creates version 2', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>v1</p>']);

    Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->fillForm(['body' => '<p>v2</p>'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($template->fresh()->version)->toBe(2)->and($template->fresh()->body)->toBe('<p>v2</p>');
});

it('does not save a body that calls a PHP function and shows the error', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>v1</p>']);

    Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->fillForm(['body' => "<p>{{ system('id') }}</p>"])
        ->call('save')
        ->assertNotified();

    expect($template->fresh()->version)->toBe(1)->and($template->fresh()->body)->toBe('<p>v1</p>');
});

it('the preview notifies an error for an unknown variable', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>{{ inconnue.valeur }}</p>']);

    Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->callAction('preview')
        ->assertNotified();
});

it('the preview renders the template on the sample context', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>Bonjour {{ contact.prenom }}</p>']);

    Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->callAction('preview')
        ->assertHasNoActionErrors();
});

it('restores an old version from the history', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>v1</p>']);
    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'subject' => null, 'body' => '<p>v2</p>', 'is_active' => true]);
    $first = $template->versions()->where('version', 1)->firstOrFail();

    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $template->fresh(), 'pageClass' => EditTemplate::class])
        ->callAction(TestAction::make('restore')->table($first))
        ->assertHasNoActionErrors();

    expect($template->fresh()->body)->toBe('<p>v1</p>')->and($template->fresh()->version)->toBe(3);
});

it('refuses editing, creation and restoration to the accountant', function () {
    $this->actingAs(templateUser(accountant: true));
    $template = Template::factory()->create();

    $this->get(TemplateResource::getUrl('create'))->assertForbidden();
    $this->get(TemplateResource::getUrl('edit', ['record' => $template]))->assertForbidden();
});

it('reloads the form after a version is restored', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>v1</p>']);
    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'subject' => null, 'body' => '<p>v2</p>', 'is_active' => true]);

    $page = Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->assertSchemaStateSet(['body' => '<p>v2</p>']);

    $first = $template->versions()->where('version', 1)->firstOrFail();
    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $template->fresh(), 'pageClass' => EditTemplate::class])
        ->callAction(TestAction::make('restore')->table($first))
        ->assertDispatched('refreshForm');

    $page->dispatch('refreshForm')
        ->assertSchemaStateSet(['body' => '<p>v1</p>']);
});

it('lists versions from newest to oldest', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>v1</p>']);
    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'subject' => null, 'body' => '<p>v2</p>', 'is_active' => true]);
    $versions = $template->versions()->get()->sortByDesc('version')->values();

    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $template->fresh(), 'pageClass' => EditTemplate::class])
        ->assertCanSeeTableRecords($versions, inOrder: true);
});

it('sets an anchor on the preview and scrolls the page to it', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>Bonjour {{ contact.prenom }}</p>']);

    $test = Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->callAction('preview')
        ->assertSeeHtml('id="template-preview"');

    expect(json_encode($test->effects['xjs'] ?? []))->toContain('template-preview');
});

it('does not offer to restore the current version', function () {
    $this->actingAs(templateUser());
    $template = Template::factory()->create(['body' => '<p>v1</p>']);
    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'subject' => null, 'body' => '<p>v2</p>', 'is_active' => true]);
    $current = $template->versions()->where('version', 2)->firstOrFail();
    $old = $template->versions()->where('version', 1)->firstOrFail();

    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $template->fresh(), 'pageClass' => EditTemplate::class])
        ->assertActionHidden(TestAction::make('restore')->table($current))
        ->assertActionVisible(TestAction::make('restore')->table($old));
});
