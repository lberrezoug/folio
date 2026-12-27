<?php

use App\Actions\Missions\CreateMission;
use App\Enums\ServiceUnit;
use App\Enums\TaskStatus;
use App\Filament\Pages\Settings\ManageMissions;
use App\Filament\Resources\Missions\MissionResource;
use App\Filament\Resources\Missions\Pages\CreateMission as CreateMissionPage;
use App\Filament\Resources\Missions\Pages\ListMissions;
use App\Filament\Resources\Missions\Pages\ViewMission;
use App\Filament\Resources\Missions\RelationManagers\AcceptanceReportsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\ChecklistItemsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\TasksRelationManager;
use App\Filament\Resources\Missions\RelationManagers\TimeSheetsRelationManager;
use App\Models\AcceptanceReport;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Mission;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\TimeEntry;
use App\Settings\MissionSettings;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
});

it('lists missions for the owner', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    Livewire::test(ListMissions::class)->assertCanSeeTableRecords([$mission]);
});

it('creates a mission from a quote', function () {
    $this->actingAs(missionOwner());
    $quote = SalesDocument::factory()->accepted()->create(['subject' => 'Audit réseau']);

    Livewire::test(CreateMissionPage::class)
        ->fillForm(['company_id' => $quote->company_id, 'sales_document_id' => $quote->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Mission::query()->firstOrFail()->title)->toBe('Audit réseau');
});

it('shows the services of the quote on the mission, without their prices', function () {
    $this->actingAs(missionOwner());
    $quote = SalesDocument::factory()->has(SalesDocumentLine::factory()->state([
        'description' => "Audit <b>x</b>\nNon compris : les corrections.", 'quantity' => '2', 'unit' => ServiceUnit::Day, 'unit_price' => '77123',
    ]), 'lines')->create();
    $mission = Mission::factory()->create(['company_id' => $quote->company_id, 'sales_document_id' => $quote->id, 'daily_rate' => null]);

    Livewire::test(ViewMission::class, ['record' => $mission->id])
        ->assertSee('Prestations du devis')->assertSeeHtml('Audit &lt;b&gt;x&lt;/b&gt;<br')->assertSee('Non compris : les corrections.')
        ->assertDontSee(Money::format($quote->lines->sole()->unit_price))->assertDontSee(Money::format($quote->lines->sole()->total));
});

it('shows no services on a mission without a quote', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create(['company_id' => Company::factory(), 'sales_document_id' => null]);

    Livewire::test(ViewMission::class, ['record' => $mission->id])->assertDontSee('Prestations du devis');
});

it('shows a business error on creation', function () {
    $this->actingAs(missionOwner());
    $quote = SalesDocument::factory()->create();

    Livewire::test(CreateMissionPage::class)
        ->fillForm(['company_id' => $quote->company_id])
        ->call('create')
        ->assertNotified('Une mission se rattache à un devis ou à un contrat.');

    expect(Mission::query()->count())->toBe(0);
});

it('checks a checklist item from the tab', function () {
    $this->actingAs(missionOwner());
    $quote = SalesDocument::factory()->create();
    $mission = app(CreateMission::class)->handle($quote->company, [], quote: $quote);
    $item = $mission->checklistItems->first();

    Livewire::test(ChecklistItemsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('toggle')->table($item));

    expect($item->fresh()->checked_at)->not->toBeNull();
});

it('adds a task', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->create();

    Livewire::test(TasksRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('create')->table(), ['title' => 'Inventaire', 'status' => TaskStatus::Todo->value])
        ->assertHasNoActionErrors();

    expect($mission->tasks()->value('title'))->toBe('Inventaire');
});

it('offers then creates the balance invoice after the acceptance report is signed', function () {
    $this->actingAs(missionOwner());
    $quote = SalesDocument::factory()
        ->hasLines(1, ['description' => 'Audit', 'quantity' => '1', 'unit' => 'flat', 'unit_price' => '100000'])
        ->accepted()
        ->create();
    $mission = app(CreateMission::class)->handle($quote->company, [], quote: $quote->fresh());
    $report = AcceptanceReport::factory()->for($mission)->create();

    Livewire::test(AcceptanceReportsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('sign')->table($report), [
            'signed_file' => UploadedFile::fake()->create('pv.pdf', 100, 'application/pdf'),
            'decision' => 'accepted',
            'signed_on' => '2026-06-14',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('PV signé — facture de solde à créer')
        ->callAction(TestAction::make('balanceInvoice')->table($report->fresh()))
        ->assertHasNoActionErrors();

    expect($mission->invoices()->count())->toBe(1);
});

it('offers then creates the time-and-materials invoice after the time sheet is validated', function () {
    $this->actingAs(missionOwner());
    $mission = Mission::factory()->withDailyRate()->create();
    TimeEntry::factory()->for($mission)->create(['worked_on' => '2026-06-03', 'minutes' => 480]);

    $manager = Livewire::test(TimeSheetsRelationManager::class, ['ownerRecord' => $mission, 'pageClass' => ViewMission::class])
        ->callAction(TestAction::make('build')->table(), ['month' => '2026-06'])
        ->assertHasNoActionErrors();

    $sheet = $mission->timeSheets()->firstOrFail();

    $manager->callAction(TestAction::make('validate')->table($sheet), ['validated_by' => 'Amine Haddad', 'validated_on' => '2026-06-14'])
        ->assertNotified('Relevé validé — facture de régie à créer')
        ->callAction(TestAction::make('timeAndMaterialsInvoice')->table($sheet->fresh()))
        ->assertHasNoActionErrors();

    expect($mission->invoices()->count())->toBe(1);
});

it('sends the progress update from the mission page', function () {
    Mail::fake();
    Artisan::call('folio:templates:import');
    (require database_path('migrations/2026_11_04_100080_update_mission_kit_templates.php'))->up();
    $this->actingAs(missionOwner());
    $contact = Contact::factory()->create(['email' => 'amine@exemple.dz']);
    $quote = SalesDocument::factory()->create(['company_id' => $contact->company_id]);
    $mission = Mission::factory()->create(['sales_document_id' => $quote->id, 'contact_id' => $contact->id]);

    Livewire::test(ViewMission::class, ['record' => $mission->id])
        ->callAction('weeklyProgress', ['to' => 'a@exemple.dz', 'subject' => 'Point', 'body' => 'Texte'])
        ->assertNotified('Point d\'avancement envoyé');
});

it('closes missions to the accountant', function () {
    $this->actingAs(missionOwner(accountant: true));
    $mission = Mission::factory()->create();

    $this->get(MissionResource::getUrl('index'))->assertForbidden();
    $this->get(MissionResource::getUrl('view', ['record' => $mission]))->assertForbidden();
    $this->get(MissionResource::getUrl('create'))->assertForbidden();
    $this->get(MissionResource::getUrl('edit', ['record' => $mission]))->assertForbidden();
    $this->get(ManageMissions::getUrl())->assertForbidden();
});

it('saves the mission settings', function () {
    $this->actingAs(missionOwner());

    Livewire::test(ManageMissions::class)
        // Internal state of a simple Repeater: one item per line, flattened on save.
        ->fillForm(['hours_per_day' => 7, 'launch_checklist' => [['label' => 'Point A']], 'closing_checklist' => [['label' => 'Point B']]])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(MissionSettings::class)->refresh();
    expect($settings->hours_per_day)->toBe(7)->and($settings->launch_checklist)->toBe(['Point A']);
});
