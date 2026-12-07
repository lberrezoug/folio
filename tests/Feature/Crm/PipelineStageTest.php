<?php

use App\Filament\Resources\PipelineStages\Pages\ManagePipelineStages;
use App\Filament\Resources\PipelineStages\PipelineStageResource;
use App\Models\PipelineStage;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('initialises the nine stages in the order of the kit', function () {
    expect(PipelineStage::query()->ordered()->pluck('name')->all())->toBe([
        'Contacté', 'Qualifié', 'Découverte faite', 'Proposition envoyée',
        'Signé', 'En cours', 'Facturé', 'Payé', 'Perdu',
    ])
        ->and(PipelineStage::query()->where('is_won', true)->pluck('name')->all())
        ->toBe(['Signé', 'En cours', 'Facturé', 'Payé'])
        ->and(PipelineStage::query()->where('is_lost', true)->pluck('name')->all())
        ->toBe(['Perdu']);
});

it('lists the stages to the owner', function () {
    $user = User::factory()->withAppAuthentication()->create();

    $this->actingAs($user)->get(PipelineStageResource::getUrl())->assertOk();
});

it('lets the owner create, edit and reorder a stage', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $stages = PipelineStage::query()->ordered()->get();

    Livewire::test(ManagePipelineStages::class)
        ->callAction(CreateAction::class, ['name' => 'Relance', 'color' => '#123456'])
        ->assertHasNoFormErrors()
        ->callTableAction(EditAction::class, $stages->first(), ['name' => 'Premier contact'])
        ->assertHasNoTableActionErrors()
        ->call('reorderTable', $stages->reverse()->pluck('id')->map(fn (int $id): string => (string) $id)->all());

    expect(PipelineStage::query()->where('name', 'Relance')->exists())->toBeTrue()
        ->and($stages->first()->fresh()->name)->toBe('Premier contact')
        ->and(PipelineStage::query()->ordered()->first()->name)->toBe('Perdu');
});

it('closes the pipeline stages to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    $this->get(PipelineStageResource::getUrl())->assertForbidden();
});
