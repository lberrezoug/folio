<?php

use App\Actions\Templates\RestoreTemplateVersion;
use App\Actions\Templates\SaveTemplate;
use App\Enums\TemplateType;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Templates\Pages\EditTemplate;
use App\Models\Template;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

function brochureBlocks(string $body = '<p>Pour {{ entreprise.raison_sociale }}, le [date].</p>'): array
{
    return [
        ['type' => 'cover', 'data' => ['title' => '[titre]', 'kicker' => 'Proposition commerciale']],
        ['type' => 'text', 'data' => ['heading' => 'Votre situation', 'body' => $body]],
    ];
}

function brochureTemplate(?array $blocks = null): Template
{
    return app(SaveTemplate::class)->handle(new Template, [
        'key' => 'brochure-test', 'type' => TemplateType::Brochure, 'name' => 'Brochure de test',
        'blocks' => $blocks ?? brochureBlocks(), 'is_active' => true,
    ]);
}

it('imports the commercial proposal as a block brochure', function () {
    $this->artisan('folio:templates:import')->assertSuccessful();

    $template = Template::forKey('proposition-commerciale');
    $types = array_column($template->blocks, 'type');

    expect($template->type)->toBe(TemplateType::Brochure)
        ->and($template->body)->toBe('')
        ->and($types[0])->toBe('cover')
        ->and($types)->toContain('phases', 'pricing', 'milestones', 'about', 'signatures')
        ->and($template->versions()->first()->blocks)->toBe($template->blocks);
});

it('saves a brochure and freezes its blocks in version 1', function () {
    $template = brochureTemplate();

    expect($template->version)->toBe(1)
        ->and($template->blocks)->toBe(brochureBlocks())
        ->and($template->versions)->toHaveCount(1)
        ->and($template->versions->first()->blocks)->toBe(brochureBlocks());
});

it('creates a version when a block changes, not when nothing changes', function () {
    $template = brochureTemplate();
    $save = app(SaveTemplate::class);

    $same = $save->handle($template, ['name' => 'Renommée', 'blocks' => brochureBlocks(), 'is_active' => true]);
    expect($same->version)->toBe(1)->and($same->name)->toBe('Renommée');

    $changed = $save->handle($template, ['name' => 'Renommée', 'blocks' => brochureBlocks('<p>Autre texte.</p>'), 'is_active' => true]);
    expect($changed->version)->toBe(2)
        ->and($changed->versions()->count())->toBe(2)
        ->and($changed->versions()->first()->blocks)->toBe(brochureBlocks());
});

it('refuses a block whose text does not compile', function () {
    brochureTemplate(brochureBlocks('<p>{{ inconnu.valeur }}</p>'));
})->throws(TemplateRenderException::class);

it('refuses a block of unknown type', function () {
    brochureTemplate([['type' => 'disparu', 'data' => []]]);
})->throws(TemplateRenderException::class);

it('refuses a brochure without blocks', function () {
    brochureTemplate([]);
})->throws(TemplateRenderException::class);

it('restores the blocks of a previous version', function () {
    $template = brochureTemplate();
    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'blocks' => brochureBlocks('<p>Version 2.</p>'), 'is_active' => true]);

    $restored = app(RestoreTemplateVersion::class)->handle($template->refresh(), $template->versions()->where('version', 1)->firstOrFail());

    expect($restored->version)->toBe(3)
        ->and($restored->blocks)->toBe(brochureBlocks());
});

it('is not offered as a contract template', function () {
    brochureTemplate();

    expect(Template::query()->where('type', TemplateType::Document->value)->where('key', 'brochure-test')->exists())->toBeFalse();
});

it('converts the kit proposal still at version 1, and leaves a modified one', function () {
    $migration = require database_path('migrations/2026_11_11_100200_convert_proposal_template_to_brochure.php');

    $original = Template::factory()->create(['key' => 'proposition-commerciale', 'type' => TemplateType::Document]);
    $migration->up();
    $converted = $original->fresh();

    expect($converted->type)->toBe(TemplateType::Brochure)
        ->and($converted->version)->toBe(2)
        ->and($converted->body)->toBe('')
        ->and(array_column($converted->blocks, 'type'))->toContain('cover', 'pricing');

    $converted->delete();
    $modified = Template::factory()->create(['key' => 'proposition-commerciale', 'type' => TemplateType::Document, 'version' => 3]);
    $migration->up();

    expect($modified->fresh()->type)->toBe(TemplateType::Document)
        ->and($modified->fresh()->blocks)->toBeNull();
});

it('opens a brochure for editing and saves its name', function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $template = brochureTemplate();

    Livewire::test(EditTemplate::class, ['record' => $template->getRouteKey()])
        ->assertOk()
        ->assertActionHidden('preview')
        ->fillForm(['name' => 'Proposition renommée'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($template->fresh()->name)->toBe('Proposition renommée')
        ->and($template->fresh()->version)->toBe(1)
        ->and($template->fresh()->blocks)->toBe(brochureBlocks());
});
