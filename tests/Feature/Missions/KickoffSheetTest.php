<?php

use App\Actions\Missions\IssueMissionSheet;
use App\Actions\Templates\SaveTemplate;
use App\Enums\MissionSheetKind;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Missions\RelationManagers\SheetsRelationManager;
use App\Models\Mission;
use App\Models\MissionSheet;
use App\Models\Template;
use App\Pdf\MissionDocumentPdf;
use App\Templates\ContextBuilder;
use App\Templates\VariableCatalog;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

function kickoffManager(Mission $mission)
{
    return Livewire::test(SheetsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class]);
}

it('documents the kick-off sheet variables', function () {
    expect(array_keys(VariableCatalog::groups()))->toContain('fiche');
});

it('provides the kick-off sheet with every catalog variable', function () {
    $sheet = MissionSheet::factory()->kickoff()->create();

    $context = app(ContextBuilder::class)->forMissionSheet($sheet);

    expect(array_keys($context['fiche']))->toEqual(array_keys(VariableCatalog::groups()['fiche']))
        ->and($context['fiche']['contact_principal'])->toBe('Main contact, 0555 00 00 00')
        ->and($context['fiche']['date_demarrage'])->toBe('20/06/2026');
});

it('renders the kit template and produces the PDF in both languages', function (string $locale) {
    Artisan::call('folio:templates:import');
    $sheet = MissionSheet::factory()->kickoff()->create();
    $sheet->mission->company->forceFill(['locale' => $locale])->save();

    $body = Template::forKey('fiche-lancement', $locale)->render(app(ContextBuilder::class)->forMissionSheet($sheet));

    expect($body)->toContain('VPN account')->toContain('Thursday 10:00')
        ->and(substr(app(MissionDocumentPdf::class)->missionSheet($sheet), 0, 5))->toBe('%PDF-');
})->with(['fr', 'en']);

it('escapes what is typed in the form', function () {
    Artisan::call('folio:templates:import');
    $sheet = MissionSheet::factory()->kickoff()->create(['data' => ['access_provided' => '<script>alert(1)</script>']]);

    $body = Template::forKey('fiche-lancement')->render(app(ContextBuilder::class)->forMissionSheet($sheet));

    expect($body)->not->toContain('<script>');
});

it('creates, edits and issues a kick-off sheet from the mission screen', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    kickoffManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'kind' => MissionSheetKind::Kickoff->value,
            'data' => ['main_contact' => 'Ms Contact', 'start_date' => '2026-06-20'],
        ])
        ->assertHasNoFormErrors();

    $sheet = $mission->sheets()->firstOrFail();
    expect($sheet->kind)->toBe(MissionSheetKind::Kickoff)->and($sheet->data['main_contact'])->toBe('Ms Contact');

    kickoffManager($mission)
        ->callAction(TestAction::make('edit')->table($sheet), ['data' => ['main_contact' => 'Mr Other']])
        ->assertHasNoFormErrors();
    expect($sheet->fresh()->data['main_contact'])->toBe('Mr Other');

    kickoffManager($mission)->callAction(TestAction::make('issue')->table($sheet));
    expect($sheet->fresh()->isIssued())->toBeTrue();

    kickoffManager($mission)
        ->assertActionHidden(TestAction::make('edit')->table($sheet))
        ->assertActionHidden(TestAction::make('delete')->table($sheet))
        ->assertActionHidden(TestAction::make('issue')->table($sheet));
});

it('does not offer a second kick-off sheet', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    MissionSheet::factory()->for($mission)->kickoff()->create();

    kickoffManager($mission)
        ->callAction(TestAction::make('create')->table(), ['kind' => MissionSheetKind::Kickoff->value, 'data' => []])
        ->assertHasActionErrors(['kind']);

    expect($mission->sheets()->count())->toBe(1);
});

it('closes the sheets to the accountant', function () {
    $sheet = MissionSheet::factory()->kickoff()->create();
    $accountant = missionOwner(true);

    expect($accountant->can('update', $sheet))->toBeFalse()
        ->and($accountant->can('delete', $sheet))->toBeFalse()
        ->and(missionOwner()->can('update', $sheet))->toBeTrue();
});

it('updates the kick-off kit template still at version 1, never a modified one', function () {
    Artisan::call('folio:templates:import');
    Template::query()->where('key', 'fiche-lancement')->update(['body' => '<p>old kit text</p>']);
    $edited = Template::forKey('fiche-lancement', 'en');
    app(SaveTemplate::class)->handle($edited, ['name' => $edited->name, 'subject' => null, 'body' => '<p>My sheet</p>', 'is_active' => true]);

    (require database_path('migrations/2026_12_03_000002_update_kickoff_sheet_kit_template.php'))->up();

    expect(Template::forKey('fiche-lancement', 'fr')->body)->toContain('{{ fiche.contact_principal }}')
        ->and(Template::forKey('fiche-lancement', 'en')->body)->toBe('<p>My sheet</p>');
});

it('refuses a delivery date before the start date', function () {
    MissionSheet::factory()->kickoff()->create(['data' => ['start_date' => '2026-07-01', 'planned_delivery_date' => '2026-06-01']]);
})->throws(ValidationException::class);

it('refuses to issue an empty sheet', function () {
    $sheet = MissionSheet::factory()->kickoff()->create(['data' => []]);

    app(IssueMissionSheet::class)->handle($sheet);
})->throws(MissionException::class);

it('prints no date for an empty date value', function () {
    $sheet = MissionSheet::factory()->kickoff()->create();
    $sheet->forceFill(['data' => ['main_contact' => 'A', 'start_date' => '']])->saveQuietly();

    expect(app(ContextBuilder::class)->forMissionSheet($sheet)['fiche']['date_demarrage'])->toBe('');
});

it('shows a notification when the sheet was issued since the form was opened', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $sheet = MissionSheet::factory()->for($mission)->kickoff()->create();

    $manager = kickoffManager($mission)->mountAction(TestAction::make('edit')->table($sheet));
    app(IssueMissionSheet::class)->handle($sheet);

    $manager->setActionData(['data' => ['main_contact' => 'Late change']])->callMountedAction();

    expect($sheet->fresh()->data['main_contact'])->not->toBe('Late change');
});

it('keeps the content of the sheet out of the activity log', function () {
    $sheet = MissionSheet::factory()->kickoff()->create(['data' => ['access_provided' => 'secret door code']]);

    expect(json_encode(Activity::query()->get()->toArray()))->not->toContain('secret door code');
});

it('shows the error on the form when the delivery date precedes the start date', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    kickoffManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'kind' => MissionSheetKind::Kickoff->value,
            'data' => ['start_date' => '2026-12-10', 'planned_delivery_date' => '2026-12-05'],
        ])
        ->assertHasActionErrors(['data.planned_delivery_date']);

    expect($mission->sheets()->count())->toBe(0);
});

it('shows the draft state in the table', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    MissionSheet::factory()->for($mission)->kickoff()->create();

    kickoffManager($mission)->assertSee('Brouillon');
});
