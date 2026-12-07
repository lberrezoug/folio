<?php

use App\Actions\Contracts\CancelContract;
use App\Actions\Contracts\CreateContract;
use App\Actions\Contracts\IssueContract;
use App\Actions\Contracts\UploadSignedContract;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\ContractException;
use App\Exceptions\LockedDocumentException;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\SalesDocument;
use Carbon\CarbonImmutable;

it('creates a draft with the attached document, titled after its type by default', function () {
    $company = Company::factory()->create();

    $contract = app(CreateContract::class)->handle(ContractType::Nda, $company, ['file_path' => 'contracts/nda.pdf']);

    expect($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->number)->toBeNull()
        ->and($contract->file_path)->toBe('contracts/nda.pdf')
        ->and($contract->title)->toBe(ContractType::Nda->getLabel());
});

it('picks up the linked quote: contact and amount', function () {
    $quote = SalesDocument::factory()->create(['total' => '250000']);
    $quote->update(['contact_id' => Contact::factory()->for($quote->company)->create()->id]);

    $contract = app(CreateContract::class)->handle(ContractType::Contract, $quote->company, ['title' => 'Contrat cadre'], quote: $quote->fresh());

    expect($contract->contact_id)->toBe($quote->fresh()->contact_id)
        ->and((string) $contract->amount)->toBe('250000.00')
        ->and($contract->title)->toBe('Contrat cadre');
});

it('refuses a contact, quote or parent contract from another company', function () {
    $company = Company::factory()->create();
    $foreignContact = Contact::factory()->create();
    $foreignQuote = SalesDocument::factory()->create();
    $foreignParent = Contract::factory()->create();
    app(IssueContract::class)->handle($foreignParent);

    expect(fn () => app(CreateContract::class)->handle(ContractType::Contract, $company, ['contact_id' => $foreignContact->id]))
        ->toThrow(ContractException::class)
        ->and(fn () => app(CreateContract::class)->handle(ContractType::Contract, $company, quote: $foreignQuote))
        ->toThrow(ContractException::class)
        ->and(fn () => app(CreateContract::class)->handle(ContractType::Addendum, $company, parent: $foreignParent))
        ->toThrow(ContractException::class);

    expect(Contract::where('company_id', $company->id)->count())->toBe(0);
});

it('refuses to issue a contract without its document', function () {
    $contract = Contract::factory()->create(['file_path' => null]);

    expect(fn () => app(IssueContract::class)->handle($contract))->toThrow(ContractException::class)
        ->and($contract->fresh()->status)->toBe(ContractStatus::Draft)
        ->and($contract->fresh()->number)->toBeNull();
});

it('uploads the signed version: issued to signed', function () {
    $contract = Contract::factory()->issued()->create();

    app(UploadSignedContract::class)->handle($contract, 'contracts/'.fake()->uuid().'.pdf', CarbonImmutable::parse('2026-06-20'));

    expect($contract->fresh()->status)->toBe(ContractStatus::Signed)
        ->and($contract->fresh()->signed_on?->toDateString())->toBe('2026-06-20')
        ->and($contract->fresh()->signed_file_path)->toStartWith('contracts/');
});

it('refuses the signed version of a draft or of a future date', function () {
    $draft = Contract::factory()->create();
    $issued = Contract::factory()->issued()->create();

    expect(fn () => app(UploadSignedContract::class)->handle($draft, 'contracts/x.pdf', CarbonImmutable::today()))
        ->toThrow(LockedDocumentException::class)
        ->and(fn () => app(UploadSignedContract::class)->handle($issued, 'contracts/x.pdf', CarbonImmutable::tomorrow()))
        ->toThrow(ContractException::class);
});

it('cancels an issued contract with a reason and keeps it', function () {
    $contract = Contract::factory()->issued()->create();

    app(CancelContract::class)->handle($contract, 'Mission annulée par le client');

    expect($contract->fresh()->status)->toBe(ContractStatus::Cancelled)
        ->and($contract->fresh()->cancellation_reason)->toBe('Mission annulée par le client');
});

it('requires a reason to cancel and refuses to cancel a draft or a signed contract', function () {
    $issued = Contract::factory()->issued()->create();

    expect(fn () => app(CancelContract::class)->handle($issued, '  '))->toThrow(ContractException::class)
        ->and(fn () => app(CancelContract::class)->handle(Contract::factory()->create(), 'Motif'))->toThrow(LockedDocumentException::class)
        ->and(fn () => app(CancelContract::class)->handle(Contract::factory()->signed()->create(), 'Motif'))->toThrow(LockedDocumentException::class);
});
