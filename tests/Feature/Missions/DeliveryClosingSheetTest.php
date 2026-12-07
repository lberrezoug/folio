<?php

use App\Actions\Missions\FileSheetScan;
use App\Actions\Missions\IssueMissionSheet;
use App\Actions\Templates\SaveTemplate;
use App\Enums\AcceptanceDecision;
use App\Enums\MissionSheetKind;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Missions\RelationManagers\SheetsRelationManager;
use App\Models\AcceptanceReport;
use App\Models\Mission;
use App\Models\MissionSheet;
use App\Models\SalesDocument;
use App\Models\Template;
use App\Pdf\MissionDocumentPdf;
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

/**
 * Stores a file the way PrivateDocumentUpload does (sheets folder, UUID name) and returns its path.
 */
function scanFile(string $uuid): string
{
    $path = 'mission-sheets/'.$uuid.'.pdf';
    Storage::disk('local')->put($path, 'scan');

    return $path;
}

function sheetsManager(Mission $mission)
{
    return Livewire::test(SheetsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class]);
}

it('documents the delivery and closing variables', function () {
    expect(array_keys(VariableCatalog::groups()))->toContain('livraison', 'cloture');
});

it('provides the delivery note with every catalog variable', function () {
    $sheet = MissionSheet::factory()->delivery()->create(['data' => [
        'delivered_on' => '2026-06-14',
        'recipient' => 'Ms Client',
        'deliverables' => [['label' => 'Audit report'], ['label' => 'Cables', 'quantity' => '12']],
        'review_on' => '2026-06-20',
        'acceptance_days' => 7,
        'notes' => 'Handed over on site',
    ]]);

    $context = app(ContextBuilder::class)->forMissionSheet($sheet);

    expect(array_keys($context['livraison']))->toEqual(array_keys(VariableCatalog::groups()['livraison']))
        ->and($context['livraison']['date'])->toBe('14/06/2026')
        ->and($context['livraison']['livrables'])->toBe("Audit report\nCables (12)")
        ->and($context['livraison']['delai'])->toBe('7')
        ->and($context['livraison']['reunion'])->toBe('20/06/2026');
});

it('provides the closing sheet with every catalog variable and ticked marks', function () {
    $sheet = MissionSheet::factory()->closing()->create();

    $context = app(ContextBuilder::class)->forMissionSheet($sheet);

    expect(array_keys($context['cloture']))->toEqual(array_keys(VariableCatalog::groups()['cloture']))
        ->and($context['cloture']['acces'])->toBe('[x]')
        ->and($context['cloture']['bilan'])->toBe('[ ]')
        ->and($context['cloture']['date'])->toBe('25/07/2026');
});

it('renders both kit templates and produces the PDFs in both languages', function (string $locale, string $kind) {
    Artisan::call('folio:templates:import');
    $sheet = MissionSheet::factory()->{$kind}()->create();
    $sheet->mission->company->forceFill(['locale' => $locale])->save();
    $kindEnum = MissionSheetKind::from($kind);

    $body = Template::forKey($kindEnum->templateKey(), $locale)->render(app(ContextBuilder::class)->forMissionSheet($sheet));

    expect($body)->toContain($kind === 'delivery' ? 'Audit report' : '[x]')
        ->and(substr(app(MissionDocumentPdf::class)->missionSheet($sheet), 0, 5))->toBe('%PDF-');
})->with([['fr', 'delivery'], ['en', 'delivery'], ['fr', 'closing'], ['en', 'closing']]);

it('escapes what is typed in the delivery form', function () {
    Artisan::call('folio:templates:import');
    $sheet = MissionSheet::factory()->delivery()->create(['data' => [
        'deliverables' => [['label' => '<script>alert(1)</script>']],
        'notes' => '<img src=x onerror=alert(1)>',
    ]]);

    $body = Template::forKey('note-livraison')->render(app(ContextBuilder::class)->forMissionSheet($sheet));

    expect($body)->not->toContain('<script>')->not->toContain('<img');
});

it('creates a delivery note and a closing sheet from the mission screen', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    sheetsManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'kind' => MissionSheetKind::Delivery->value,
            'data' => ['deliverables' => [['label' => 'Audit report', 'quantity' => '1']], 'acceptance_days' => 5],
        ])
        ->assertHasNoFormErrors();

    sheetsManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'kind' => MissionSheetKind::Closing->value,
            'data' => ['access_revoked' => true, 'remarks' => 'All good'],
        ])
        ->assertHasNoFormErrors();

    expect($mission->sheets()->pluck('kind')->map(fn ($kind) => $kind->value)->all())->toBe(['delivery', 'closing']);
});

it('requires at least one deliverable on the delivery form', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    sheetsManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'kind' => MissionSheetKind::Delivery->value,
            'data' => ['deliverables' => []],
        ])
        ->assertHasActionErrors(['data.deliverables']);
});

it('offers another delivery note but no second closing sheet', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    MissionSheet::factory()->for($mission)->delivery()->create();
    MissionSheet::factory()->for($mission)->closing()->create();

    sheetsManager($mission)->assertActionVisible(TestAction::make('create')->table());

    sheetsManager($mission)
        ->callAction(TestAction::make('create')->table(), ['kind' => MissionSheetKind::Closing->value, 'data' => []])
        ->assertHasActionErrors(['kind']);
});

it('files the signed scan of an issued delivery note, once', function () {
    $sheet = MissionSheet::factory()->delivery()->create();
    app(IssueMissionSheet::class)->handle($sheet);

    app(FileSheetScan::class)->handle($sheet->fresh(), scanFile('11111111-2222-3333-4444-555555555555'));

    expect($sheet->fresh()->signed_file_path)->toBe('mission-sheets/11111111-2222-3333-4444-555555555555.pdf');

    app(FileSheetScan::class)->handle($sheet->fresh(), scanFile('66666666-7777-8888-9999-000000000000'));
})->throws(LockedDocumentException::class);

it('refuses a scan on a draft or on a kind that is not signed', function (string $kind, bool $issue) {
    $sheet = MissionSheet::factory()->{$kind}()->create();
    $issue && app(IssueMissionSheet::class)->handle($sheet);

    app(FileSheetScan::class)->handle($sheet->fresh(), scanFile('11111111-2222-3333-4444-555555555555'));
})->with([['delivery', false], ['closing', true]])->throws(MissionException::class);

it('files and downloads the signed scan from the screen', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $sheet = MissionSheet::factory()->for($mission)->delivery()->create();
    app(IssueMissionSheet::class)->handle($sheet);

    sheetsManager($mission)->assertActionVisible(TestAction::make('fileScan')->table($sheet))
        ->callAction(TestAction::make('fileScan')->table($sheet), ['scan' => UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf')])
        ->assertHasNoActionErrors();

    $path = (string) $sheet->fresh()->signed_file_path;
    expect($path)->toStartWith('mission-sheets/');
    Storage::disk('local')->assertExists($path);

    sheetsManager($mission)
        ->assertActionHidden(TestAction::make('fileScan')->table($sheet))
        ->assertActionVisible(TestAction::make('downloadScan')->table($sheet));
});

it('reminds the owner of the balance invoice when a closing sheet is issued', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create(['sales_document_id' => SalesDocument::factory()->accepted()->create()->id]);
    $closing = MissionSheet::factory()->for($mission)->closing()->create();
    AcceptanceReport::factory()->for($mission)->create([
        'decision' => AcceptanceDecision::Accepted, 'signed_on' => '2026-06-14', 'signed_file_path' => 'acceptance-reports/pv.pdf',
    ]);

    sheetsManager($mission)
        ->callAction(TestAction::make('issue')->table($closing))
        ->assertNotified(__('missions.sheets.issue.balance_reminder'));
});

it('updates the delivery and closing kit templates still at version 1, never a modified one', function () {
    Artisan::call('folio:templates:import');
    Template::query()->whereIn('key', ['note-livraison', 'cloture-mission'])->update(['body' => '<p>old kit text</p>']);
    $edited = Template::forKey('cloture-mission', 'en');
    app(SaveTemplate::class)->handle($edited, ['name' => $edited->name, 'subject' => null, 'body' => '<p>My closing</p>', 'is_active' => true]);

    (require database_path('migrations/2026_12_04_000001_update_delivery_closing_kit_templates.php'))->up();

    expect(Template::forKey('note-livraison', 'fr')->body)->toContain('{{ livraison.livrables|nl2br }}')
        ->and(Template::forKey('cloture-mission', 'fr')->body)->toContain('{{ cloture.acces }}')
        ->and(Template::forKey('cloture-mission', 'en')->body)->toBe('<p>My closing</p>');
});

it('prints the acceptance period typed in the form, which arrives as a string', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    sheetsManager($mission)
        ->callAction(TestAction::make('create')->table(), [
            'kind' => MissionSheetKind::Delivery->value,
            'data' => ['deliverables' => [['label' => 'Report']], 'acceptance_days' => '7'],
        ])
        ->assertHasNoFormErrors();

    $sheet = $mission->sheets()->firstOrFail();

    expect($sheet->data['acceptance_days'])->toBe(7)
        ->and(app(ContextBuilder::class)->forMissionSheet($sheet)['livraison']['delai'])->toBe('7');
});

it('reads a stored string period too', function () {
    $sheet = MissionSheet::factory()->delivery()->create();
    $sheet->forceFill(['data' => ['deliverables' => [['label' => 'A']], 'acceptance_days' => '9']])->saveQuietly();

    expect(app(ContextBuilder::class)->forMissionSheet($sheet)['livraison']['delai'])->toBe('9');
});

it('refuses to issue a closing sheet that only has the default date', function () {
    $sheet = MissionSheet::factory()->closing()->create(['data' => ['closed_on' => '2026-06-15']]);

    app(IssueMissionSheet::class)->handle($sheet);
})->throws(MissionException::class);

it('refuses a scan path that is not a fresh upload of the sheets folder', function (string $path) {
    Storage::disk('local')->put('contracts/secret.pdf', 'x');
    Storage::disk('local')->put('mission-sheets/not-a-uuid.pdf', 'x');
    $sheet = MissionSheet::factory()->delivery()->create();
    app(IssueMissionSheet::class)->handle($sheet);

    app(FileSheetScan::class)->handle($sheet->fresh(), $path);
})->with([
    'another folder' => 'contracts/secret.pdf',
    'traversal' => 'mission-sheets/../.env',
    'no uuid' => 'mission-sheets/not-a-uuid.pdf',
    'missing file' => 'mission-sheets/11111111-2222-3333-4444-555555555555.pdf',
])->throws(MissionException::class);

it('refuses a path already attached to another sheet', function () {
    $path = 'mission-sheets/11111111-2222-3333-4444-555555555555.pdf';
    Storage::disk('local')->put($path, 'x');
    $first = MissionSheet::factory()->delivery()->create();
    $second = MissionSheet::factory()->delivery()->create();
    app(IssueMissionSheet::class)->handle($first);
    app(IssueMissionSheet::class)->handle($second);
    app(FileSheetScan::class)->handle($first->fresh(), $path);

    app(FileSheetScan::class)->handle($second->fresh(), $path);
})->throws(MissionException::class);

it('never deletes a file it does not own when a tampered scan is refused', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $sheet = MissionSheet::factory()->for($mission)->delivery()->create();
    app(IssueMissionSheet::class)->handle($sheet);
    Storage::disk('local')->put('contracts/someone-elses.pdf', 'precious');

    sheetsManager($mission)
        ->mountAction(TestAction::make('fileScan')->table($sheet))
        ->setActionData(['scan' => ['tampered' => 'contracts/someone-elses.pdf']])
        ->callMountedAction();

    Storage::disk('local')->assertExists('contracts/someone-elses.pdf');
    expect($sheet->fresh()->signed_file_path)->toBeNull();
});

it('refuses a line break inside a single-line field', function (string $field) {
    $data = $field === 'label'
        ? ['deliverables' => [['label' => "A\nFake line (1)"]]]
        : ['recipient' => "Ms\nClient"];

    MissionSheet::factory()->delivery()->create(['data' => $data]);
})->with(['label', 'recipient'])->throws(ValidationException::class);

it('keeps line breaks in the multi-line fields', function () {
    $sheet = MissionSheet::factory()->delivery()->create(['data' => [
        'deliverables' => [['label' => 'A']], 'notes' => "line one\nline two",
    ]]);

    expect($sheet->fresh()->data['notes'])->toBe("line one\nline two");
});

it('closes the scan actions to the accountant', function () {
    $sheet = MissionSheet::factory()->delivery()->issued()->create();
    $accountant = missionOwner(true);

    expect($accountant->can('update', $sheet))->toBeFalse()
        ->and($accountant->can('view', $sheet))->toBeFalse();
});

it('deletes the uploaded file when the scan is refused', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();
    $sheet = MissionSheet::factory()->for($mission)->delivery()->create();
    app(IssueMissionSheet::class)->handle($sheet);

    $manager = sheetsManager($mission)->mountAction(TestAction::make('fileScan')->table($sheet));
    app(FileSheetScan::class)->handle($sheet->fresh(), scanFile('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'));
    $before = Storage::disk('local')->allFiles();

    $manager->setActionData(['scan' => UploadedFile::fake()->create('late.pdf', 20, 'application/pdf')])->callMountedAction();

    expect($sheet->fresh()->signed_file_path)->toBe(scanFile('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'))
        ->and(Storage::disk('local')->allFiles())->toBe($before);
});
