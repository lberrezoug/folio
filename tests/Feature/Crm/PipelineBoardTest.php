<?php

use App\Filament\Pages\PipelineBoard;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function stage(string $name): PipelineStage
{
    return PipelineStage::query()->where('name', $name)->firstOrFail();
}

it('shows one column per stage, in order', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $opportunity = Opportunity::factory()->inStage('Qualifié')->create(['title' => 'Refonte intranet']);

    $this->get(PipelineBoard::getUrl())
        ->assertOk()
        ->assertSeeInOrder(['Contacté', 'Qualifié', 'Découverte faite', 'Proposition envoyée', 'Perdu'])
        ->assertSee('Refonte intranet');
});

it('moves an opportunity from Contacted to Proposal sent (phase completion criterion)', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($owner);
    $opportunity = Opportunity::factory()->inStage('Contacté')->create();

    foreach (['Qualifié', 'Découverte faite', 'Proposition envoyée'] as $name) {
        Livewire::test(PipelineBoard::class)
            ->call('moveCard', (string) $opportunity->id, (string) stage($name)->id)
            ->assertDispatched('kanban-card-moved');
    }

    expect($opportunity->fresh()->stage->name)->toBe('Proposition envoyée');

    $moves = Activity::query()
        ->where('subject_type', $opportunity->getMorphClass())
        ->where('subject_id', $opportunity->id)
        ->where('event', 'updated')
        ->orderBy('id')
        ->get();

    expect($moves)->toHaveCount(3)
        ->and($moves->last()->attribute_changes->get('attributes')['pipeline_stage_id'])->toBe(stage('Proposition envoyée')->id)
        ->and($moves->last()->causer_id)->toBe($owner->id);
});

it('orders the card between its neighbours', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $first = Opportunity::factory()->inStage('Qualifié')->create();
    $second = Opportunity::factory()->inStage('Qualifié')->create();
    $card = Opportunity::factory()->inStage('Contacté')->create();

    Livewire::test(PipelineBoard::class)
        ->call('moveCard', (string) $card->id, (string) stage('Qualifié')->id, (string) $first->id, (string) $second->id);

    $position = $card->fresh()->position;
    expect(bccomp($position, $first->fresh()->position, 10))->toBe(1)
        ->and(bccomp($position, $second->fresh()->position, 10))->toBe(-1);
});

it('forbids the accountant to move a card', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());
    $opportunity = Opportunity::factory()->inStage('Contacté')->create();

    $this->get(PipelineBoard::getUrl())->assertForbidden();

    // Even if access to the page were reopened, moveCard checks the update policy.
    expect(auth()->user()->can('update', $opportunity))->toBeFalse();

    expect($opportunity->fresh()->stage->name)->toBe('Contacté');
});

it('refuses a move to a nonexistent stage', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $opportunity = Opportunity::factory()->inStage('Contacté')->create();

    Livewire::test(PipelineBoard::class)
        ->call('moveCard', (string) $opportunity->id, '999999')
        ->assertNotDispatched('kanban-card-moved');

    expect($opportunity->fresh()->stage->name)->toBe('Contacté');
});

it('loads the board stylesheet, without a front-end build', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $this->get(PipelineBoard::getUrl())->assertOk()->assertSee('flowforge-modern', escape: false);
});
