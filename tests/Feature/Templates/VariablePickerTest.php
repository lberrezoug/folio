<?php

use App\Actions\Templates\SaveTemplate;
use App\Enums\TemplateType;
use App\Filament\Resources\Templates\Pages\CreateTemplate;
use App\Filament\Resources\Templates\Pages\EditTemplate;
use App\Filament\Resources\Templates\Schemas\TemplateForm;
use App\Models\Template;
use App\Models\User;
use App\Templates\TemplateRenderer;
use App\Templates\VariableCatalog;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function pickerOwner(): User
{
    return User::factory()->withAppAuthentication()->create();
}

it('renders each variable inserted by the picker with its sample', function () {
    $renderer = new TemplateRenderer;
    $context = VariableCatalog::sample();

    foreach (VariableCatalog::groups() as $group => $variables) {
        foreach ($variables as $name => $variable) {
            $html = $renderer->render('<p>'.VariableCatalog::snippet($group, $name).'</p>', $context);

            expect($html)->toBe('<p>'.e($variable['example']).'</p>');
        }
    }
});

it('saves and renders a template created with inserted variables', function () {
    $this->actingAs(pickerOwner());

    Livewire::test(CreateTemplate::class)
        ->fillForm([
            'key' => 'relance-test',
            'type' => 'email',
            'name' => 'Relance test',
            'subject' => 'Facture '.VariableCatalog::snippet('facture', 'numero'),
            'body' => '<p>Bonjour '.VariableCatalog::snippet('contact', 'prenom').', il reste '
                .VariableCatalog::snippet('facture', 'restant_du').'.</p>',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $template = Template::where('key', 'relance-test')->firstOrFail();
    $context = VariableCatalog::sample();

    expect($template->render($context))->toBe('<p>Bonjour Amine, il reste 90 000,00 DA.</p>')
        ->and($template->renderSubject($context))->toBe('Facture FAC-2026-001');
});

it('renders a variable inserted in a body passed through the rich editor (HTML entities)', function () {
    $template = app(SaveTemplate::class)->handle(new Template, [
        'key' => 'editeur-riche',
        'type' => 'document',
        'name' => 'Éditeur riche',
        'body' => '<p>{{ contact.prenom|default(&quot;ami&quot;) }} — {{ entreprise.raison_sociale }}</p>',
        'is_active' => true,
    ]);

    expect($template->render(VariableCatalog::sample()))->toBe('<p>Amine — Société Exemple</p>');
});

it('does not extend the allowlist: a variable outside the catalog is still refused', function () {
    $this->actingAs(pickerOwner());

    Livewire::test(CreateTemplate::class)
        ->fillForm([
            'key' => 'hors-catalogue',
            'type' => 'document',
            'name' => 'Hors catalogue',
            'body' => '<p>{{ contact.inconnu }}</p>',
            'is_active' => true,
        ])
        ->call('create');

    expect(Template::where('key', 'hors-catalogue')->exists())->toBeFalse();
});

it('limits the highlighted categories by template type and key', function () {
    $prospection = TemplateForm::pickerData(TemplateType::Email, 'prospection-premier-contact');
    $relance = TemplateForm::pickerData(TemplateType::Email, 'relance-1-j1');
    $nouveau = TemplateForm::pickerData(TemplateType::Document, null);

    expect($prospection['relevant'])->not->toContain('facture')
        ->and($relance['relevant'])->toContain('facture')
        ->and($nouveau['relevant'])->toBe(array_keys(VariableCatalog::groups()))
        ->and(collect($prospection['groups'])->pluck('id')->all())->toBe(array_keys(VariableCatalog::groups()));
});

it('shows the variable picker on the template edit page', function () {
    $this->actingAs(pickerOwner());
    $template = Template::factory()->create();

    Livewire::test(EditTemplate::class, ['record' => $template->id])
        ->assertSee('Variables disponibles')
        ->assertSee('Insérer une variable');
});
