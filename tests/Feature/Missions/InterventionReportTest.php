<?php

use App\Enums\InterventionResult;
use App\Models\InterventionReport;
use App\Models\Mission;
use Illuminate\Validation\ValidationException;

it('records an intervention report on a mission', function () {
    $mission = Mission::factory()->create();

    $report = InterventionReport::factory()->for($mission)->create([
        'arrived_at' => '09:00', 'left_at' => '12:30', 'result' => InterventionResult::Partial, 'billed_minutes' => 210,
    ]);

    expect($mission->interventionReports)->toHaveCount(1)
        ->and($report->result->getLabel())->toBe('Partiellement résolu');
});

it('refuses a departure time before the arrival', function () {
    InterventionReport::factory()->create(['arrived_at' => '14:00', 'left_at' => '13:00']);
})->throws(ValidationException::class);
