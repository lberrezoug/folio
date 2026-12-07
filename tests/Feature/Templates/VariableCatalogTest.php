<?php

use App\Enums\TemplateType;
use App\Templates\VariableCatalog;

it('gives a French label to each catalog category', function () {
    $labels = VariableCatalog::groupLabels();

    expect(array_keys($labels))->toEqualCanonicalizing(array_keys(VariableCatalog::groups()))
        ->and($labels['parametres'])->toBe('Paramètres')
        ->and($labels['pv'])->toBe('Procès-verbal');
});

it('writes a variable\'s syntax with double braces', function () {
    expect(VariableCatalog::snippet('contact', 'prenom'))->toBe('{{ contact.prenom }}');
});

it('does not offer invoice variables to a prospecting email', function () {
    $categories = VariableCatalog::categoriesFor(TemplateType::Email, 'prospection-premier-contact');

    expect($categories)->toContain('parametres', 'entreprise', 'contact')
        ->and($categories)->not->toContain('facture')
        ->and($categories)->not->toContain('devis')
        ->and($categories)->not->toContain('contrat');
});

it('offers invoice and reminder variables to an invoice reminder', function () {
    expect(VariableCatalog::categoriesFor(TemplateType::Email, 'relance-1-j1'))
        ->toContain('facture', 'relance');
});

it('offers every category for an unknown or not yet entered key', function () {
    $all = array_keys(VariableCatalog::groups());

    expect(VariableCatalog::categoriesFor(TemplateType::Document, 'mon-modele'))->toBe($all)
        ->and(VariableCatalog::categoriesFor(null, null))->toBe($all)
        ->and(VariableCatalog::categoriesFor(TemplateType::Email, ''))->toBe($all);
});

it('only offers categories that exist, in catalog order', function () {
    $all = array_keys(VariableCatalog::groups());

    foreach (['prospection-premier-contact', 'pv-reception', 'rapport-intervention', 'avancement-hebdo', 'cgp'] as $key) {
        $categories = VariableCatalog::categoriesFor(TemplateType::Document, $key);

        expect(array_diff($categories, $all))->toBe([])
            ->and($categories)->toBe(array_values(array_intersect($all, $categories)));
    }
});

it('covers each kit template with dedicated categories', function () {
    $manifest = require resource_path('templates/kit/fr/manifest.php');
    $all = array_keys(VariableCatalog::groups());

    foreach ($manifest as $entry) {
        $categories = VariableCatalog::categoriesFor(TemplateType::from($entry['type']), $entry['key']);

        expect($categories)->not->toBe($all, "Le modèle {$entry['key']} n'a pas de catégories dédiées");
    }
});
