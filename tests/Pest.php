<?php

use App\Enums\SalesDocumentStatus;
use App\Enums\ServiceUnit;
use App\Models\Document;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

// Without RefreshDatabase: child processes must see the committed data.
pest()->extend(TestCase::class)
    ->in('Concurrency');

pest()->extend(TestCase::class)
    ->use(DatabaseMigrations::class)
    ->in('Restore');

/**
 * Panel user with MFA already configured (mission tests).
 */
function missionOwner(bool $accountant = false): User
{
    $factory = User::factory()->withAppAuthentication();

    return ($accountant ? $factory->accountant() : $factory)->create();
}

/**
 * Issued quote with one line (225,000.00 DA), for the multi-page document tests.
 */
function proposalIssuedQuote(string $number = 'DEV-2026-014'): SalesDocument
{
    $quote = SalesDocument::factory()->create(['subject' => 'Remise à niveau']);
    SalesDocumentLine::factory()->create([
        'sales_document_id' => $quote->id, 'description' => 'Audit', 'quantity' => '5', 'unit' => ServiceUnit::Day, 'unit_price' => '45000.00',
    ]);
    $quote->refresh()->forceFill([
        'number' => $number, 'status' => SalesDocumentStatus::Sent, 'issued_on' => '2026-11-10', 'valid_until' => '2026-12-10',
    ])->save();

    return $quote;
}

/**
 * Proposal draft ready to finalize: no field to fill in, quote issued.
 */
function proposalReadyDocument(?array $blocks = null, ?SalesDocument $quote = null): Document
{
    $quote ??= proposalIssuedQuote();

    return Document::factory()->create([
        'company_id' => $quote->company_id,
        'sales_document_id' => $quote->id,
        'title' => 'Proposition Atlas',
        'blocks' => $blocks ?? [
            ['type' => 'cover', 'data' => ['title' => 'Remise à niveau', 'reference_line' => 'Réf. {{ devis.numero }}']],
            ['type' => 'text', 'data' => ['heading' => 'Contexte', 'body' => '<p>Pour {{ entreprise.raison_sociale }}.</p>']],
            ['type' => 'pricing', 'data' => ['heading' => 'Investissement']],
        ],
    ]);
}
