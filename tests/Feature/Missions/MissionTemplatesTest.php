<?php

use App\Actions\Missions\BuildTimeSheet;
use App\Actions\Templates\SaveTemplate;
use App\Models\AcceptanceReport;
use App\Models\InterventionReport;
use App\Models\Mission;
use App\Models\Template;
use App\Models\TimeEntry;
use App\Pdf\MissionDocumentPdf;
use App\Pdf\TimeSheetPdf;
use App\Templates\ContextBuilder;
use App\Templates\VariableCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('documents the new variable groups', function () {
    expect(array_keys(VariableCatalog::groups()))->toContain('pv', 'rapport', 'avancement');
});

it('provides the acceptance report with every catalog variable', function () {
    $mission = Mission::factory()->create();
    $report = AcceptanceReport::factory()->for($mission)->create(['deliverables' => "Rapport\nPlan"]);

    $context = app(ContextBuilder::class)->forAcceptanceReport($report);

    foreach (['pv', 'mission', 'devis', 'contrat', 'entreprise', 'parametres', 'contact'] as $group) {
        expect(array_keys($context[$group]))->toEqual(array_keys(VariableCatalog::groups()[$group]));
    }

    expect($context['pv']['livrables'])->toBe("Rapport\nPlan")
        ->and($context['mission']['intitule'])->toBe($mission->title);
});

it('renders the kit templates with the mission contexts', function () {
    Artisan::call('folio:templates:import');
    (require database_path('migrations/2026_11_04_100080_update_mission_kit_templates.php'))->up();
    $mission = Mission::factory()->create();
    $pv = AcceptanceReport::factory()->for($mission)->create();
    $intervention = InterventionReport::factory()->for($mission)->create(['work_done' => 'Remplacement du switch']);
    $contexts = app(ContextBuilder::class);

    expect(Template::forKey('pv-reception')->render($contexts->forAcceptanceReport($pv)))->toContain($mission->title)
        ->and(Template::forKey('rapport-intervention')->render($contexts->forInterventionReport($intervention)))->toContain('Remplacement du switch');
});

it('produces the PDFs of the acceptance report, the report and the time sheet', function () {
    Artisan::call('folio:templates:import');
    $mission = Mission::factory()->create();
    TimeEntry::factory()->for($mission)->create(['worked_on' => '2026-06-03', 'minutes' => 480, 'description' => 'Cadrage']);
    $sheet = app(BuildTimeSheet::class)->handle($mission, 2026, 6);
    $pv = AcceptanceReport::factory()->for($mission)->create();
    $intervention = InterventionReport::factory()->for($mission)->create();

    expect(substr(app(MissionDocumentPdf::class)->acceptanceReport($pv), 0, 5))->toBe('%PDF-')
        ->and(substr(app(MissionDocumentPdf::class)->interventionReport($intervention), 0, 5))->toBe('%PDF-')
        ->and(substr(app(TimeSheetPdf::class)->render($sheet), 0, 5))->toBe('%PDF-')
        ->and(app(TimeSheetPdf::class)->html($sheet))->toContain('Cadrage')->toContain('1,00');
});

it('updates a kit template still at version 1, never a modified one', function () {
    Artisan::call('folio:templates:import');
    $edited = Template::forKey('pv-reception');
    app(SaveTemplate::class)->handle($edited, ['name' => $edited->name, 'subject' => null, 'body' => '<p>Mon PV</p>', 'is_active' => true]);

    (require database_path('migrations/2026_11_04_100080_update_mission_kit_templates.php'))->up();

    expect(Template::forKey('pv-reception')->body)->toBe('<p>Mon PV</p>')
        ->and(Template::forKey('avancement-hebdo')->body)->toContain('{{ avancement.realise|nl2br }}');
});
