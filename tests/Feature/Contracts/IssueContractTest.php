<?php

use App\Actions\Contracts\CancelContract;
use App\Actions\Contracts\CreateContract;
use App\Actions\Contracts\IssueContract;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Exceptions\ContractException;
use App\Exceptions\LockedDocumentException;
use App\Models\Contract;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('numbers contracts and NDAs consecutively, without gaps', function () {
    $a = Contract::factory()->create();
    $b = Contract::factory()->nda()->create();

    app(IssueContract::class)->handle($a);
    app(IssueContract::class)->handle($b);

    expect($a->number)->toBe('CTR-2026-001')
        ->and($b->number)->toBe('CTR-2026-002')
        ->and($a->status)->toBe(ContractStatus::Issued)
        ->and($a->issued_on?->toDateString())->toBe('2026-06-15');
});

it('resets numbering to 1 on January 1st', function () {
    app(IssueContract::class)->handle(Contract::factory()->create());

    $this->travelTo(CarbonImmutable::parse('2027-01-04 09:00', 'Africa/Algiers'));
    $next = Contract::factory()->create();
    app(IssueContract::class)->handle($next);

    expect($next->number)->toBe('CTR-2027-001');
});

it('numbers addenda from the parent contract', function () {
    $parent = Contract::factory()->create();
    app(IssueContract::class)->handle($parent);

    $first = Contract::factory()->addendumOf($parent)->create();
    $second = Contract::factory()->addendumOf($parent)->create();
    app(IssueContract::class)->handle($first);
    app(IssueContract::class)->handle($second);

    expect($first->number)->toBe('CTR-2026-001-A1')->and($second->number)->toBe('CTR-2026-001-A2');
});

it('does not consume the contracts counter for an addendum', function () {
    $parent = Contract::factory()->create();
    app(IssueContract::class)->handle($parent);
    app(IssueContract::class)->handle(Contract::factory()->addendumOf($parent)->create());

    $next = Contract::factory()->create();
    app(IssueContract::class)->handle($next);

    expect($next->number)->toBe('CTR-2026-002');
});

it('keeps the number of a cancelled addendum: no gap and no reuse', function () {
    $parent = Contract::factory()->create();
    app(IssueContract::class)->handle($parent);
    $first = Contract::factory()->addendumOf($parent)->create();
    app(IssueContract::class)->handle($first);
    app(CancelContract::class)->handle($first, 'Erreur de saisie');

    $second = Contract::factory()->addendumOf($parent)->create();
    app(IssueContract::class)->handle($second);

    expect($second->number)->toBe('CTR-2026-001-A2');
});

it('refuses an addendum on a contract that is not issued', function () {
    $parent = Contract::factory()->create();

    expect(fn () => app(CreateContract::class)->handle(
        ContractType::Addendum, $parent->company, parent: $parent,
    ))->toThrow(ContractException::class);
});

it('refuses an addendum without a parent contract', function () {
    expect(fn () => app(CreateContract::class)->handle(
        ContractType::Addendum, Contract::factory()->create()->company,
    ))->toThrow(ContractException::class);
});

it('refuses an addendum on an addendum or on a cancelled contract', function () {
    $parent = Contract::factory()->create();
    app(IssueContract::class)->handle($parent);
    $addendum = Contract::factory()->addendumOf($parent)->create();
    app(IssueContract::class)->handle($addendum);

    expect(fn () => app(CreateContract::class)->handle(
        ContractType::Addendum, $parent->company, parent: $addendum,
    ))->toThrow(ContractException::class);

    app(CancelContract::class)->handle($parent->refresh(), 'Annulé');

    expect(fn () => app(CreateContract::class)->handle(
        ContractType::Addendum, $parent->company, parent: $parent,
    ))->toThrow(ContractException::class);
});

it('refuses to issue a contract that is already issued', function () {
    $contract = Contract::factory()->create();
    app(IssueContract::class)->handle($contract);

    expect(fn () => app(IssueContract::class)->handle($contract))
        ->toThrow(LockedDocumentException::class);
});

it('consumes no number if issuance fails', function () {
    $parent = Contract::factory()->create();
    $addendum = Contract::factory()->addendumOf($parent)->create();

    expect(fn () => app(IssueContract::class)->handle($addendum))->toThrow(ContractException::class);

    $next = Contract::factory()->create();
    app(IssueContract::class)->handle($next);

    expect($next->number)->toBe('CTR-2026-001');
});
