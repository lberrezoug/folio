<?php

use App\Actions\Templates\SaveTemplate;
use App\Enums\TemplateType;
use App\Filament\Resources\Documents\DocumentResource;
use App\Filament\Resources\Documents\Pages\EditDocument;
use App\Filament\Resources\Documents\Pages\ListDocuments;
use App\Filament\Resources\Documents\Pages\ViewDocument;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function documentUser(bool $accountant = false): User
{
    $factory = User::factory()->withAppAuthentication();

    return ($accountant ? $factory->accountant() : $factory)->create();
}

function documentBrochure(): Template
{
    return app(SaveTemplate::class)->handle(new Template, [
        'key' => 'proposition-commerciale', 'type' => TemplateType::Brochure, 'name' => 'Proposition commerciale',
        'is_active' => true,
        'blocks' => [
            ['type' => 'cover', 'data' => ['title' => '[titre]']],
            ['type' => 'text', 'data' => ['heading' => 'Votre situation', 'body' => '<p>[contexte]</p>']],
        ],
    ]);
}

it('lists documents for the owner and refuses them to the accountant', function () {
    $document = Document::factory()->create();

    $this->actingAs(documentUser());
    Livewire::test(ListDocuments::class)->assertCanSeeTableRecords([$document]);

    $this->actingAs(documentUser(accountant: true));
    $this->get(DocumentResource::getUrl('index'))->assertForbidden();
    $this->get(DocumentResource::getUrl('edit', ['record' => $document]))->assertForbidden();
    $this->get(DocumentResource::getUrl('view', ['record' => $document]))->assertForbidden();
});

it('generates a proposal from the quote page', function () {
    $this->actingAs(documentUser());
    $template = documentBrochure();
    $quote = SalesDocument::factory()->create(['subject' => 'Audit de sécurité']);

    Livewire::test(EditQuote::class, ['record' => $quote->getRouteKey()])
        ->assertActionVisible('generateProposal')
        ->callAction('generateProposal', ['template_id' => $template->id, 'title' => 'Proposition — Audit de sécurité'])
        ->assertHasNoActionErrors();

    $document = Document::query()->sole();
    expect($document->sales_document_id)->toBe($quote->id)
        ->and($document->title)->toBe('Proposition — Audit de sécurité')
        ->and($document->blocks)->toBe($template->blocks);
});

it('does not offer to generate a proposal without a brochure template', function () {
    $this->actingAs(documentUser());
    $quote = SalesDocument::factory()->create();

    Livewire::test(EditQuote::class, ['record' => $quote->getRouteKey()])->assertActionHidden('generateProposal');
});

it('edits the title and blocks of a draft', function () {
    $this->actingAs(documentUser());
    $document = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->assertOk()
        ->fillForm(['title' => 'Titre revu'])
        ->set('data.blocks', [
            'a' => ['type' => 'text', 'data' => ['heading' => 'Contexte', 'body' => '<p>Pour {{ entreprise.raison_sociale }}.</p>', 'new_page' => false]],
            'b' => ['type' => 'callout', 'data' => ['title' => 'À retenir', 'body' => '<p>Un point.</p>']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $document->fresh();
    expect($fresh->title)->toBe('Titre revu')
        ->and(array_column($fresh->blocks, 'type'))->toBe(['text', 'callout'])
        ->and($fresh->blocks[0]['data'])->toBe(['heading' => 'Contexte', 'body' => '<p>Pour {{ entreprise.raison_sociale }}.</p>']);
});

it('does not save a block whose text does not compile', function () {
    $this->actingAs(documentUser());
    $document = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])
        ->set('data.blocks', ['a' => ['type' => 'text', 'data' => ['body' => '<p>{{ inconnu.x }}</p>']]])
        ->call('save')
        ->assertNotified('Document non enregistré');

    expect($document->fresh()->blocks)->toBe($document->blocks);
});

it('does not open a finalized document for editing but shows it read-only', function () {
    $this->actingAs(documentUser());
    $document = Document::factory()->finalized()->create();

    $this->get(DocumentResource::getUrl('edit', ['record' => $document]))->assertForbidden();
    Livewire::test(ViewDocument::class, ['record' => $document->getRouteKey()])->assertOk();
});

it('deletes a draft', function () {
    $this->actingAs(documentUser());
    $document = Document::factory()->create();

    Livewire::test(EditDocument::class, ['record' => $document->getRouteKey()])->callAction('delete');

    expect(Document::find($document->id))->toBeNull();
});
