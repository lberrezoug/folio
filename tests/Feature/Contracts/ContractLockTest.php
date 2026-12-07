<?php

use App\Enums\ContractStatus;
use App\Exceptions\LockedDocumentException;
use App\Models\Contract;
use App\Models\User;

it('lets a draft be edited and deleted', function () {
    $contract = Contract::factory()->create();

    $contract->update(['title' => 'Nouveau titre', 'file_path' => 'contracts/autre.pdf']);
    $contract->delete();

    expect(Contract::find($contract->id))->toBeNull();
});

dataset('frozen fields', [
    'document' => [['file_path' => 'contracts/autre.pdf']],
    'title' => [['title' => 'Autre']],
    'amount' => [['amount' => '1.00']],
    'number' => [['number' => 'CTR-2026-999']],
    'start date' => [['starts_on' => '2027-01-01']],
]);

it('refuses to edit an issued contract', function (array $changes) {
    $contract = Contract::factory()->issued()->create();

    expect(fn () => $contract->forceFill($changes)->save())->toThrow(LockedDocumentException::class);
})->with('frozen fields');

it('refuses to delete an issued or numbered contract', function () {
    $issued = Contract::factory()->issued()->create();
    $numbered = Contract::factory()->create(['number' => 'CTR-2026-500']);

    expect(fn () => $issued->delete())->toThrow(LockedDocumentException::class)
        ->and(fn () => $numbered->delete())->toThrow(LockedDocumentException::class);
});

it('refuses to turn an issued contract back into a draft', function () {
    $contract = Contract::factory()->issued()->create();

    expect(fn () => $contract->forceFill(['status' => ContractStatus::Draft])->save())
        ->toThrow(LockedDocumentException::class);
});

it('lets the status and signed version of an issued contract evolve', function () {
    $contract = Contract::factory()->issued()->create();

    $contract->forceFill([
        'status' => ContractStatus::Signed,
        'signed_on' => '2026-06-20',
        'signed_file_path' => 'contracts/abc.pdf',
    ])->save();

    expect($contract->fresh()->status)->toBe(ContractStatus::Signed);
});

it('lets an issued contract be cancelled with a reason', function () {
    $contract = Contract::factory()->issued()->create();

    $contract->forceFill(['status' => ContractStatus::Cancelled, 'cancellation_reason' => 'Mission annulée'])->save();

    expect($contract->fresh()->status)->toBe(ContractStatus::Cancelled);
});

it('refuses any modification of a signed contract, even its status', function () {
    $contract = Contract::factory()->signed()->create();

    expect(fn () => $contract->forceFill(['status' => ContractStatus::Cancelled])->save())
        ->toThrow(LockedDocumentException::class)
        ->and(fn () => $contract->forceFill(['signed_file_path' => 'contracts/autre.pdf'])->save())
        ->toThrow(LockedDocumentException::class)
        ->and(fn () => $contract->delete())->toThrow(LockedDocumentException::class);
});

it('keeps the accountant read-only', function () {
    $accountant = User::factory()->accountant()->create();
    $owner = User::factory()->create();
    $draft = Contract::factory()->create();
    $issued = Contract::factory()->issued()->create();

    expect($accountant->can('viewAny', Contract::class))->toBeFalse()
        ->and($accountant->can('create', Contract::class))->toBeFalse()
        ->and($accountant->can('update', $draft))->toBeFalse()
        ->and($owner->can('update', $draft))->toBeTrue()
        ->and($owner->can('update', $issued))->toBeFalse()
        ->and($owner->can('delete', $issued))->toBeFalse()
        ->and($owner->can('issue', $draft))->toBeTrue()
        ->and($owner->can('issue', $issued))->toBeFalse()
        ->and($owner->can('uploadSigned', $issued))->toBeTrue()
        ->and($owner->can('cancel', $issued))->toBeTrue()
        ->and($accountant->can('cancel', $issued))->toBeFalse();
});
