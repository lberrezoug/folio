<?php

use App\Actions\Contracts\IssueContract;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Contracts\Pages\CreateContract;
use App\Filament\Resources\Contracts\Pages\EditContract;
use App\Filament\Resources\Contracts\Pages\ListContracts;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Models\Company;
use App\Models\Contract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

function contractUser(bool $accountant = false): User
{
    $factory = User::factory()->withAppAuthentication();

    return ($accountant ? $factory->accountant() : $factory)->create();
}

function issuedContract(): Contract
{
    $contract = Contract::factory()->create();
    app(IssueContract::class)->handle($contract);

    return $contract->fresh();
}

it('lists contracts to the owner', function () {
    $this->actingAs(contractUser());
    $contract = Contract::factory()->create();

    Livewire::test(ListContracts::class)->assertCanSeeTableRecords([$contract]);
});

it('creates a draft with the attached document', function () {
    $this->actingAs(contractUser());
    $company = Company::factory()->create(['legal_name' => 'Sarl Horizon']);

    Livewire::test(CreateContract::class)
        ->fillForm([
            'type' => ContractType::Contract->value,
            'company_id' => $company->id,
            'title' => 'Contrat Horizon',
            'file_path' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf'),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $contract = Contract::query()->firstOrFail();

    expect($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->file_path)->toStartWith('contracts/')
        ->and(Storage::disk('local')->exists((string) $contract->file_path))->toBeTrue();
});

it('requires a parent contract for an addendum and creates it from an issued contract', function () {
    $this->actingAs(contractUser());
    $parent = issuedContract();

    Livewire::test(CreateContract::class)
        ->fillForm([
            'type' => ContractType::Addendum->value,
            'company_id' => $parent->company_id,
            'title' => 'Avenant 1',
        ])
        ->call('create')
        ->assertHasFormErrors(['parent_id']);

    Livewire::test(CreateContract::class)
        ->fillForm([
            'type' => ContractType::Addendum->value,
            'company_id' => $parent->company_id,
            'parent_id' => $parent->id,
            'title' => 'Avenant 1',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Contract::where('type', ContractType::Addendum)->firstOrFail()->parent_id)->toBe($parent->id);
});

it('edits the draft then closes editing after issuance', function () {
    $this->actingAs(contractUser());
    $contract = Contract::factory()->create();
    Storage::disk('local')->put((string) $contract->file_path, 'contenu');

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->fillForm(['title' => 'Titre corrigé'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($contract->fresh()->title)->toBe('Titre corrigé');

    app(IssueContract::class)->handle($contract);

    $this->get(ContractResource::getUrl('edit', ['record' => $contract]))->assertForbidden();
});

it('issues from the record page and assigns the number', function () {
    $this->actingAs(contractUser());
    $contract = Contract::factory()->create();

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('issue')
        ->assertNotified();

    expect($contract->fresh()->number)->toBe('CTR-2026-001');
});

it('uploads the signed version: the contract becomes signed and the file is stored under a UUID name', function () {
    $this->actingAs(contractUser());
    $contract = issuedContract();

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('uploadSigned', data: [
            'signed_file' => UploadedFile::fake()->create('scan.pdf', 800, 'application/pdf'),
            'signed_on' => '2026-06-14',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $contract->refresh();

    expect($contract->status)->toBe(ContractStatus::Signed)
        ->and($contract->signed_file_path)->toMatch('#^signed-contracts/[0-9a-f-]{36}\.pdf$#');

    Storage::disk('local')->assertExists($contract->signed_file_path);
});

it('refuses a file of another type or over 10 MB', function (UploadedFile $file) {
    $this->actingAs(contractUser());
    $contract = issuedContract();

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('uploadSigned', data: ['signed_file' => $file, 'signed_on' => '2026-06-14'])
        ->assertHasActionErrors(['signed_file']);

    expect($contract->fresh()->status)->toBe(ContractStatus::Issued);
})->with([
    'exécutable' => fn () => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
    'trop lourd' => fn () => UploadedFile::fake()->create('scan.pdf', 10241, 'application/pdf'),
]);

it('cancels an issued contract with a mandatory reason', function () {
    $this->actingAs(contractUser());
    $contract = issuedContract();

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('cancel', data: ['reason' => ''])
        ->assertHasActionErrors(['reason']);

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('cancel', data: ['reason' => 'Mission annulée'])
        ->assertNotified();

    expect($contract->fresh()->status)->toBe(ContractStatus::Cancelled);
});

it('leaves no action on a signed contract, except downloads', function () {
    $this->actingAs(contractUser());
    $contract = Contract::factory()->signed()->create();

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->assertActionHidden('issue')
        ->assertActionHidden('uploadSigned')
        ->assertActionHidden('cancel')
        ->assertActionVisible('downloadDocument')
        ->assertActionVisible('downloadSigned');
});

it('closes contracts to the accountant', function () {
    $this->actingAs(contractUser(accountant: true));
    $issued = issuedContract();

    $this->get(ContractResource::getUrl('index'))->assertForbidden();
    $this->get(ContractResource::getUrl('create'))->assertForbidden();
    $this->get(ContractResource::getUrl('view', ['record' => $issued]))->assertForbidden();
});

it('downloads the attached document under the contract number', function () {
    $this->actingAs(contractUser());
    $contract = issuedContract();
    Storage::disk('local')->put((string) $contract->file_path, 'contenu');

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('downloadDocument')
        ->assertFileDownloaded('CTR-2026-001.pdf');
});

it('downloads the signed version', function () {
    $this->actingAs(contractUser());
    $contract = Contract::factory()->signed()->create();
    Storage::disk('local')->put($contract->signed_file_path, 'contenu');

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->callAction('downloadSigned')
        ->assertFileDownloaded();
});

it('shows no English label on a contract record page', function () {
    $this->actingAs(contractUser());
    $contract = Contract::factory()->create();

    Livewire::test(ViewContract::class, ['record' => $contract->id])
        ->assertSee('Document')
        ->assertDontSee('File path');
});
