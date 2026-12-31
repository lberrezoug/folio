<?php

use App\Actions\Missions\DeleteMission;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\Pages\EditMission;
use App\Models\AcceptanceReport;
use App\Models\InterventionReport;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\MissionSheet;
use App\Models\TimeEntry;
use App\Models\TimeSheet;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(missionOwner()));

it('says how much recorded time a deletion erases', function () {
    $mission = Mission::factory()->create();
    TimeEntry::factory()->for($mission)->create(['minutes' => 750]);

    Livewire::test(EditMission::class, ['record' => $mission->id])->mountAction(DeleteAction::class)
        ->assertMountedActionModalSee('12 h 30 de temps saisi')->callMountedAction();

    expect(Mission::query()->count())->toBe(0)->and(TimeEntry::query()->count())->toBe(0);
});

it('does not speak of time when there is none', function () {
    $mission = Mission::factory()->create();

    Livewire::test(EditMission::class, ['record' => $mission->id])->mountAction(DeleteAction::class)
        ->assertMountedActionModalSee(__('missions.delete.plain'))->assertMountedActionModalDontSee('temps saisi, qui');
});

it('explains why a mission cannot be deleted, instead of failing', function (string $model, string $blocker) {
    $mission = Mission::factory()->create();
    $model::factory()->create(['mission_id' => $mission->id]);

    expect($mission->deletionBlockers())->toBe([$blocker])
        ->and(fn () => app(DeleteMission::class)->handle($mission))->toThrow(MissionException::class, __('missions.delete.blockers.'.$blocker));

    Livewire::test(EditMission::class, ['record' => $mission->id])->mountAction(DeleteAction::class)
        ->assertMountedActionModalSee(__('missions.delete.blockers.'.$blocker))->callMountedAction()
        ->assertNotified(MissionException::notDeletable([$blocker])->getMessage());

    expect($mission->fresh())->not->toBeNull();
})->with([
    [TimeSheet::class, 'time_sheets'],
    [InterventionReport::class, 'intervention_reports'],
    [AcceptanceReport::class, 'acceptance_reports'],
    [MissionSheet::class, 'sheets'],
    [Invoice::class, 'invoices'],
]);
