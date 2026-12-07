<?php

use App\Actions\Missions\CreateMission;
use App\Actions\Missions\ToggleChecklistItem;
use App\Enums\ChecklistPhase;
use App\Models\SalesDocument;
use App\Settings\MissionSettings;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('copies the kit checklists into each new mission', function () {
    $quote = SalesDocument::factory()->create();

    $mission = app(CreateMission::class)->handle($quote->company, [], quote: $quote);

    $launch = $mission->checklistItems->where('phase', ChecklistPhase::Launch)->sortBy('position')->pluck('label')->values()->all();
    $closing = $mission->checklistItems->where('phase', ChecklistPhase::Closing)->sortBy('position')->pluck('label')->values()->all();

    expect($launch)->toHaveCount(5)
        ->and($launch[0])->toBe('Devis signé avec la mention « Bon pour accord », date et cachet')
        ->and($closing)->toHaveCount(5)
        ->and($closing[0])->toBe('Accès, comptes, clés et badges fournis par le client désactivés ou rendus, par écrit');
});

it('keeps a mission\'s checklist when the settings change', function () {
    $quote = SalesDocument::factory()->create();
    $mission = app(CreateMission::class)->handle($quote->company, [], quote: $quote);

    $settings = app(MissionSettings::class);
    $settings->launch_checklist = ['Autre point'];
    $settings->save();

    expect($mission->fresh()->checklistItems->where('phase', ChecklistPhase::Launch))->toHaveCount(5);
});

it('checks then unchecks a checklist item', function () {
    $quote = SalesDocument::factory()->create();
    $item = app(CreateMission::class)->handle($quote->company, [], quote: $quote)->checklistItems->first();

    $checked = app(ToggleChecklistItem::class)->handle($item);
    expect($checked->checked_at?->format('d/m/Y H:i'))->toBe('15/06/2026 10:00');

    $unchecked = app(ToggleChecklistItem::class)->handle($checked);
    expect($unchecked->checked_at)->toBeNull();
});
