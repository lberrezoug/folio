<?php

use App\Actions\Documents\CreateDocument;
use App\Actions\Documents\SaveDocumentDraft;
use App\Actions\Templates\SaveTemplate;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\TemplateType;
use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\TemplateRenderException;
use App\Models\Contact;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\Template;

function proposalTemplate(): Template
{
    return app(SaveTemplate::class)->handle(new Template, [
        'key' => 'proposition-test', 'type' => TemplateType::Brochure, 'name' => 'Proposition',
        'is_active' => true,
        'blocks' => [
            ['type' => 'cover', 'data' => ['title' => '[titre]', 'client_line' => 'Pour {{ entreprise.raison_sociale }}']],
            ['type' => 'text', 'data' => ['heading' => 'Votre situation', 'body' => '<p>[contexte]</p>']],
            ['type' => 'pricing', 'data' => ['heading' => 'Investissement']],
        ],
    ]);
}

it('generates a proposal draft from a quote', function () {
    $template = proposalTemplate();
    $quote = SalesDocument::factory()->create(['subject' => 'Remise à niveau']);
    $contact = Contact::factory()->create(['company_id' => $quote->company_id]);
    $quote->update(['contact_id' => $contact->id]);

    $document = app(CreateDocument::class)->handle($quote, $template);

    expect($document->type)->toBe(DocumentType::Proposal)
        ->and($document->status)->toBe(DocumentStatus::Draft)
        ->and($document->title)->toBe('Proposition — Remise à niveau')
        ->and($document->company_id)->toBe($quote->company_id)
        ->and($document->contact_id)->toBe($contact->id)
        ->and($document->sales_document_id)->toBe($quote->id)
        ->and($document->template_id)->toBe($template->id)
        ->and($document->template_version)->toBe(1)
        ->and($document->blocks)->toBe($template->blocks)
        ->and($document->versions)->toHaveCount(0);
});

it('takes the given title', function () {
    $document = app(CreateDocument::class)->handle(SalesDocument::factory()->create(), proposalTemplate(), 'Offre Atlas');

    expect($document->title)->toBe('Offre Atlas');
});

it('refuses a proforma', function () {
    app(CreateDocument::class)->handle(SalesDocument::factory()->proforma()->create(), proposalTemplate());
})->throws(DocumentException::class);

it('refuses a template that is not an active brochure', function (Closure $template) {
    app(CreateDocument::class)->handle(SalesDocument::factory()->create(), $template());
})->with([
    'document' => [fn () => Template::factory()->create()],
    'e-mail' => [fn () => Template::factory()->email()->create()],
    'inactive brochure' => [fn () => tap(proposalTemplate())->update(['is_active' => false])],
])->throws(DocumentException::class);

it('saves the draft with normalised blocks', function () {
    $document = app(CreateDocument::class)->handle(SalesDocument::factory()->create(), proposalTemplate());

    $saved = app(SaveDocumentDraft::class)->handle($document, [
        'title' => 'Nouveau titre',
        'blocks' => [['type' => 'text', 'data' => ['heading' => null, 'body' => '<p>Pour {{ entreprise.raison_sociale }}.</p>', 'new_page' => false]]],
    ]);

    expect($saved->title)->toBe('Nouveau titre')
        ->and($saved->blocks)->toBe([['type' => 'text', 'data' => ['body' => '<p>Pour {{ entreprise.raison_sociale }}.</p>']]]);
});

it('refuses to save a block that does not compile or an empty list', function (array $blocks) {
    $document = app(CreateDocument::class)->handle(SalesDocument::factory()->create(), proposalTemplate());

    app(SaveDocumentDraft::class)->handle($document, ['title' => 'Titre', 'blocks' => $blocks]);
})->with([
    'unknown variable' => [[['type' => 'text', 'data' => ['body' => '<p>{{ inconnu.x }}</p>']]]],
    'unknown type' => [[['type' => 'disparu', 'data' => []]]],
    'empty' => [[]],
])->throws(TemplateRenderException::class);

it('refuses to save a finalised document', function () {
    $document = Document::factory()->finalized()->create();

    app(SaveDocumentDraft::class)->handle($document, ['title' => 'Autre', 'blocks' => $document->blocks]);
})->throws(LockedDocumentException::class);
