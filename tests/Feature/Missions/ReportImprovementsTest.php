<?php

use App\Actions\Templates\SaveTemplate;
use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Missions\RelationManagers\AcceptanceReportsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\InterventionReportsRelationManager;
use App\Models\AcceptanceReport;
use App\Models\InterventionReport;
use App\Models\Mission;
use App\Models\Template;
use App\Templates\ContextBuilder;
use App\Templates\VariableCatalog;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

function reportsManager(Mission $mission)
{
    return Livewire::test(InterventionReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class]);
}

function reportFile(string $uuid, string $extension = 'png'): string
{
    $path = 'intervention-reports/'.$uuid.'.'.$extension;
    Storage::disk('local')->put($path, 'file');

    return $path;
}

it('keeps the materials used and the attachments of an intervention report', function () {
    $path = reportFile('11111111-2222-3333-4444-555555555555');
    $report = InterventionReport::factory()->create(['materials' => "Switch 24 ports\nPatch cables x4", 'attachments' => [$path]]);

    expect($report->fresh()->materials)->toBe("Switch 24 ports\nPatch cables x4")
        ->and($report->fresh()->attachments)->toBe([$path]);
});

it('refuses an attachment path that is not a stored file of the reports folder', function (string $path) {
    InterventionReport::factory()->create(['attachments' => [$path]]);
})->with(['exports/full.zip', 'intervention-reports/../.env', 'intervention-reports/not-a-uuid.png', 'intervention-reports/11111111-2222-3333-4444-555555555555.exe'])
    ->throws(ValidationException::class);

it('refuses more than ten attachments', function () {
    $paths = array_map(fn (int $i): string => reportFile(sprintf('aaaaaaaa-bbbb-cccc-dddd-%012d', $i)), range(1, 11));

    InterventionReport::factory()->create(['attachments' => $paths]);
})->throws(ValidationException::class);

it('deletes the files that are removed from a report, and those of a deleted report', function () {
    $one = reportFile('11111111-2222-3333-4444-555555555555');
    $two = reportFile('66666666-7777-8888-9999-000000000000');
    $report = InterventionReport::factory()->create(['attachments' => [$one, $two]]);

    $report->update(['attachments' => [$one]]);

    Storage::disk('local')->assertExists($one);
    Storage::disk('local')->assertMissing($two);

    $report->delete();

    Storage::disk('local')->assertMissing($one);
});

it('adds attachments from the screen and downloads one', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    reportsManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'intervened_on' => '2026-06-15',
            'request' => 'Outage',
            'work_done' => 'Replaced the switch',
            'result' => 'resolved',
            'materials' => 'Switch 24 ports',
            'attachments' => [UploadedFile::fake()->image('photo.png'), UploadedFile::fake()->create('bon.pdf', 50, 'application/pdf')],
        ])
        ->assertHasNoFormErrors();

    $report = $mission->interventionReports()->firstOrFail();

    expect($report->attachments)->toHaveCount(2)
        ->and($report->attachments[0])->toStartWith('intervention-reports/');
    Storage::disk('local')->assertExists($report->attachments[0]);

    reportsManager($mission)
        ->assertActionVisible(TestAction::make('attachments')->table($report))
        ->callAction(TestAction::make('attachments')->table($report), ['file' => '1'])
        ->assertHasNoActionErrors()
        ->assertFileDownloaded();
});

it('refuses to download an attachment that does not exist', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $report = InterventionReport::factory()->for($mission)->create(['attachments' => [reportFile('11111111-2222-3333-4444-555555555555')]]);

    reportsManager($mission)
        ->callAction(TestAction::make('attachments')->table($report), ['file' => '7'])
        ->assertHasActionErrors(['file']);
});

it('hides the attachments action when there is none', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $report = InterventionReport::factory()->for($mission)->create();

    reportsManager($mission)->assertActionHidden(TestAction::make('attachments')->table($report));
});

it('refuses a tampered attachment path from the screen', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    Storage::disk('local')->put('exports/full-export.zip', 'everything');

    reportsManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'intervened_on' => '2026-06-15', 'request' => 'x', 'work_done' => 'y', 'result' => 'resolved',
            'attachments' => ['tampered' => 'exports/full-export.zip'],
        ])
        ->assertHasActionErrors(['attachments']);

    expect($mission->interventionReports()->count())->toBe(0);
    Storage::disk('local')->assertExists('exports/full-export.zip');
});

it('prints the materials used in the intervention report', function () {
    Artisan::call('folio:templates:import');
    $report = InterventionReport::factory()->create(['materials' => "Switch 24 ports\nPatch cables x4"]);

    $context = app(ContextBuilder::class)->forInterventionReport($report);
    $body = Template::forKey('rapport-intervention', 'fr')->render($context);

    expect(array_keys($context['rapport']))->toEqual(array_keys(VariableCatalog::groups()['rapport']))
        ->and($context['rapport']['materiel'])->toBe("Switch 24 ports\nPatch cables x4")
        ->and($body)->toContain('Switch 24 ports');
});

it('updates the intervention report kit template still at version 1, never a modified one', function () {
    Artisan::call('folio:templates:import');
    Template::query()->where('key', 'rapport-intervention')->update(['body' => '<p>old kit text</p>']);
    $edited = Template::forKey('rapport-intervention', 'en');
    app(SaveTemplate::class)->handle($edited, ['name' => $edited->name, 'subject' => null, 'body' => '<p>My report</p>', 'is_active' => true]);

    (require database_path('migrations/2026_12_05_000004_update_intervention_report_kit_template.php'))->up();

    expect(Template::forKey('rapport-intervention', 'fr')->body)->toContain('{{ rapport.materiel|nl2br }}')
        ->and(Template::forKey('rapport-intervention', 'en')->body)->toBe('<p>My report</p>');
});

it('edits the deliverables of an acceptance report as a list of lines', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('create')->table(), [
            'delivered_on' => '2026-06-14',
            'deliverable_items' => [['item' => 'Audit report'], ['item' => 'Action plan']],
        ])
        ->assertHasNoFormErrors();

    $report = $mission->acceptanceReports()->firstOrFail();

    expect($report->deliverables)->toBe("Audit report\nAction plan");

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->mountAction(TestAction::make('edit')->table($report))
        ->assertSchemaStateSet(fn (array $state): bool => array_values($state['deliverable_items']) === ['Audit report', 'Action plan']);
});

it('refuses an empty line in the list of deliverables', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('create')->table(), ['delivered_on' => '2026-06-14', 'deliverable_items' => [['item' => 'Audit'], ['item' => '  ']]])
        ->assertHasActionErrors();
});

it('requires at least one deliverable', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('create')->table(), ['delivered_on' => '2026-06-14', 'deliverable_items' => []])
        ->assertHasActionErrors(['deliverable_items']);
});

it('keeps the old text of the deliverables when an existing report is opened', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $report = AcceptanceReport::factory()->for($mission)->create(['deliverables' => "Rapport d'audit\nPlan d'action"]);

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->mountAction(TestAction::make('edit')->table($report))
        ->assertSchemaStateSet(fn (array $state): bool => array_values($state['deliverable_items']) === ["Rapport d'audit", "Plan d'action"]);
});

it('saves an edited list of deliverables back as lines of text', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $report = AcceptanceReport::factory()->for($mission)->create(['deliverables' => "Audit\nPlan"]);

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('edit')->table($report), ['deliverable_items' => [['item' => 'Audit'], ['item' => 'Plan'], ['item' => 'Training']]])
        ->assertHasNoActionErrors();

    expect($report->fresh()->deliverables)->toBe("Audit\nPlan\nTraining");
});

it('refuses a file that already belongs to another report', function () {
    $path = reportFile('11111111-2222-3333-4444-555555555555');
    InterventionReport::factory()->create(['attachments' => [$path]]);

    InterventionReport::factory()->create(['attachments' => [$path]]);
})->throws(ValidationException::class);

it('keeps the file of another report when one report drops its own', function () {
    $mine = reportFile('11111111-2222-3333-4444-555555555555');
    $theirs = reportFile('66666666-7777-8888-9999-000000000000');
    $report = InterventionReport::factory()->create(['attachments' => [$mine, $theirs]]);
    InterventionReport::factory()->create(['attachments' => []]);

    $report->update(['attachments' => [$theirs]]);

    Storage::disk('local')->assertMissing($mine);
    Storage::disk('local')->assertExists($theirs);
});

it('does not serve a path that is not a report file', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    Storage::disk('local')->put('exports/secret.zip', 'x');
    $report = InterventionReport::factory()->for($mission)->create();
    $report->forceFill(['attachments' => ['exports/secret.zip']])->saveQuietly();

    reportsManager($mission)
        ->callAction(TestAction::make('attachments')->table($report), ['file' => '1'])
        ->assertStatus(404);
});

it('refuses a download index that is not a number', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $report = InterventionReport::factory()->for($mission)->create(['attachments' => [reportFile('11111111-2222-3333-4444-555555555555')]]);

    reportsManager($mission)
        ->callAction(TestAction::make('attachments')->table($report), ['file' => 'abc'])
        ->assertHasActionErrors(['file']);
});

it('keeps a deliverable that is just a zero, and refuses a line break inside an item', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('create')->table(), ['delivered_on' => '2026-06-14', 'deliverable_items' => [['item' => '0'], ['item' => 'Plan']]])
        ->assertHasNoActionErrors();

    expect($mission->acceptanceReports()->firstOrFail()->deliverables)->toBe("0\nPlan");

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('create')->table(), ['delivered_on' => '2026-06-14', 'deliverable_items' => [['item' => "Audit\nFake line"]]])
        ->assertHasActionErrors();
});

it('prints the materials in the english kit template too', function () {
    Artisan::call('folio:templates:import');
    $report = InterventionReport::factory()->create(['materials' => 'Switch 24 ports']);

    $body = Template::forKey('rapport-intervention', 'en')->render(app(ContextBuilder::class)->forInterventionReport($report));

    expect($body)->toContain('Materials used')->toContain('Switch 24 ports');
});
