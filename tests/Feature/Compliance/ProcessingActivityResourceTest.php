<?php

use App\Filament\Resources\ProcessingActivities\Pages\ManageProcessingActivities;
use App\Filament\Resources\ProcessingActivities\ProcessingActivityResource;
use App\Models\ProcessingActivity;
use App\Models\User;
use App\Pdf\ProcessingRegisterPdf;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function registerFields(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Prospection commerciale',
        'purpose' => 'Suivre les échanges avec les prospects',
        'legal_basis' => 'Intérêt légitime',
        'data_subjects' => 'Contacts des entreprises prospectées',
        'data_categories' => 'Nom, fonction, coordonnées professionnelles',
        'recipients' => 'L\'auto-entrepreneur ; l\'hébergeur (sous-traitant)',
        'retention' => '3 ans après le dernier échange',
        'security_measures' => 'Double authentification, chiffrement des coordonnées',
        'transfers' => 'Aucun',
    ];
}

it('provides the initial register: billing, accounting and access security', function () {
    expect(ProcessingActivity::query()->count())->toBe(3)
        ->and(ProcessingActivity::query()->pluck('recipients')->implode(' '))->toContain('hébergeur');
});

it('lists the register to the owner', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())
        ->get(ProcessingActivityResource::getUrl())
        ->assertOk()
        ->assertSee('Gestion commerciale et facturation');
});

it('refuses the register to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())
        ->get(ProcessingActivityResource::getUrl())
        ->assertForbidden();
});

it('adds a processing activity and logs it', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageProcessingActivities::class)
        ->callAction(CreateAction::class, registerFields())
        ->assertHasNoFormErrors();

    $activity = ProcessingActivity::query()->where('name', 'Prospection commerciale')->sole();

    expect($activity->retention)->toBe('3 ans après le dernier échange')
        ->and(Activity::query()->whereMorphedTo('subject', $activity)->where('event', 'created')->exists())->toBeTrue();
});

it('requires the mandatory fields of the register', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageProcessingActivities::class)
        ->callAction(CreateAction::class, registerFields(['name' => '', 'purpose' => '', 'legal_basis' => '', 'retention' => '']))
        ->assertHasFormErrors(['name' => 'required', 'purpose' => 'required', 'legal_basis' => 'required', 'retention' => 'required']);
});

it('edits a processing activity', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $activity = ProcessingActivity::query()->firstOrFail();

    Livewire::test(ManageProcessingActivities::class)
        ->callTableAction(EditAction::class, $activity, registerFields(['name' => 'Facturation clients']))
        ->assertHasNoFormErrors();

    expect($activity->fresh()->name)->toBe('Facturation clients');
});

it('restores a deleted processing activity', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $activity = ProcessingActivity::query()->firstOrFail();
    $activity->delete();

    Livewire::test(ManageProcessingActivities::class)
        ->filterTable('trashed', true)
        ->callTableAction(RestoreAction::class, $activity);

    expect($activity->fresh()->trashed())->toBeFalse();
});

it('exports the register as PDF', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageProcessingActivities::class)
        ->callAction('exportPdf')
        ->assertFileDownloaded('registre-des-traitements.pdf');

    expect(app(ProcessingRegisterPdf::class)->html())
        ->toContain('REGISTRE DES TRAITEMENTS')
        ->toContain('Gestion commerciale et facturation')
        ->toContain('loi 18-07');
});
