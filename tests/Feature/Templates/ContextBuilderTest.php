<?php

use App\Models\Company;
use App\Models\Contact;
use App\Models\SalesDocument;
use App\Templates\ContextBuilder;
use App\Templates\VariableCatalog;

it('only contains arrays of strings', function () {
    $company = Company::factory()->create();
    $contact = Contact::factory()->for($company)->create();
    $quote = SalesDocument::factory()->for($company)->create(['contact_id' => $contact->id]);

    $walk = function (array $values) use (&$walk): void {
        foreach ($values as $value) {
            is_array($value) ? $walk($value) : expect($value)->toBeString();
        }
    };

    $walk(app(ContextBuilder::class)->forSalesDocument($quote));
});

it('covers every documented catalog key', function () {
    $company = Company::factory()->create();
    $quote = SalesDocument::factory()->for($company)->create();
    $context = app(ContextBuilder::class)->forSalesDocument($quote);

    foreach (VariableCatalog::groups() as $group => $variables) {
        if (in_array($group, ['devis', 'parametres', 'entreprise', 'contact', 'mission'], true)) {
            expect(array_keys($context[$group]))->toEqualCanonicalizing(array_keys($variables));
        }
    }
});
