<?php

use App\Enums\CeilingLevel;
use App\Enums\InboundRequestStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\CeilingGauge;
use App\Filament\Widgets\CollectionsByMonth;
use App\Filament\Widgets\MonthSummary;
use App\Filament\Widgets\PipelineByStage;
use App\Filament\Widgets\TodoToday;
use App\Models\DunningDraft;
use App\Models\InboundRequest;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Settings\TaxSettings;
use App\Support\DashboardMetrics;
use App\Support\DashboardTodo;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Africa/Algiers'));
    $this->owner = missionOwner();
    $this->actingAs($this->owner);
    $this->invoice = Invoice::factory()->issued()->create(['total' => '9000000.00']);
});

function dashboardSetCeiling(string $amount): void
{
    $settings = app(TaxSettings::class);
    $settings->annual_revenue_ceiling = $amount;
    $settings->save();
}

it('greets the user by first name, under the current date', function () {
    $this->owner->update(['name' => 'Karim Benali']);

    $this->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('Bonjour Karim')
        ->assertSee('Lundi 15 juin 2026')
        ->assertSeeLivewire(CeilingGauge::class)
        ->assertSeeLivewire(TodoToday::class)
        ->assertSeeLivewire(PipelineByStage::class);
});

it('shows the year revenue, the remainder under the ceiling, the IFU and the projection', function () {
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-06-02', 'amount' => '300000']);
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-03-02', 'amount' => '200000']);

    // 500 000 DA in 166 days of a 365-day year: about 1 099 000 DA at December 31st.
    Livewire::test(CeilingGauge::class)
        ->assertSee('Chiffre d\'affaires encaissé en 2026')
        ->assertSee(Money::number('500000', 0))
        ->assertSee('10 % du plafond annuel de '.Money::format('5000000', 0), escape: false)
        ->assertSee(Money::format('4500000', 0))
        ->assertSee(Money::format('10000', 0))
        ->assertSee('minimum annuel')
        ->assertSee(Money::format('1099000', 0));
});

it('flags a projection above the alert threshold and the exceeded ceiling', function () {
    dashboardSetCeiling('1000000.00');
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-06-02', 'amount' => '1200000']);

    Livewire::test(CeilingGauge::class)
        ->assertSee('Plafond dépassé')
        ->assertSee('fo-tone-text-danger', escape: false);
});

it('computes the projection, the alert level, pending quotes and the pipeline', function () {
    $metrics = app(DashboardMetrics::class);
    $today = CarbonImmutable::today();

    expect($metrics->projection($today))->toBeNull();

    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-06-02', 'amount' => '166000']);
    Payment::factory()->for($this->invoice)->cancelled()->create(['paid_on' => '2026-06-03', 'amount' => '50000']);
    SalesDocument::factory()->issued()->create(['total' => '120000.00']);
    SalesDocument::factory()->issued()->create(['total' => '30000.00']);
    SalesDocument::factory()->create(['total' => '999.00']);
    $stage = PipelineStage::query()->ordered()->where('is_won', false)->where('is_lost', false)->firstOrFail();
    Opportunity::factory()->create(['pipeline_stage_id' => $stage->id, 'estimated_amount' => '100000']);
    Opportunity::factory()->create(['pipeline_stage_id' => $stage->id, 'estimated_amount' => null]);
    Opportunity::factory()->inStage('Perdu')->create(['estimated_amount' => '500000']);

    $stages = $metrics->pipelineByStage();

    expect((string) $metrics->projection($today))->toBe('365000.00')
        ->and($metrics->monthPaymentCount($today))->toBe(1)
        ->and($metrics->pendingQuotes()['count'])->toBe(2)
        ->and((string) $metrics->pendingQuotes()['amount'])->toBe('150000.00')
        ->and($stages[0])->toMatchArray(['name' => $stage->name, 'count' => 2])
        ->and((string) $stages[0]['amount'])->toBe('100000.00')
        ->and(array_column($stages, 'name'))->not->toContain('Perdu')
        ->and($metrics->levelFor(BigDecimal::of('4000000')))->toBe(CeilingLevel::Warning)
        ->and($metrics->levelFor(BigDecimal::of('4750000')))->toBe(CeilingLevel::Danger)
        ->and($metrics->levelFor(BigDecimal::of('5000000.01')))->toBe(CeilingLevel::Exceeded);
});

it('gathers requests, dunning, actions and overdue invoices in "To do today"', function () {
    InboundRequest::factory()->create(['from_name' => 'Yasmine Belkacem', 'subject' => 'Refonte du SI']);
    InboundRequest::factory()->create(['from_name' => 'Déjà traitée', 'status' => InboundRequestStatus::Processed]);
    $dunned = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 10]);
    $unpaid = Invoice::factory()->issued()->create(['total' => '2000.00', 'payment_term_days' => 10]);
    $this->travelTo(CarbonImmutable::parse('2026-07-01 10:00', 'Africa/Algiers'));
    DunningDraft::factory()->for($dunned)->create();
    Opportunity::factory()->create(['next_action' => 'Rédiger la proposition', 'next_action_date' => '2026-07-01']);
    Opportunity::factory()->create(['next_action' => 'Envoyer les questions', 'next_action_date' => '2026-06-30']);
    Opportunity::factory()->create(['next_action' => 'Démo plus tard', 'next_action_date' => '2026-07-02']);
    Opportunity::factory()->inStage('Perdu')->create(['next_action' => 'Archiver', 'next_action_date' => '2026-06-01']);

    $todo = app(DashboardTodo::class)->for($this->owner, CarbonImmutable::today());
    $titles = array_column($todo['items'], 'title');

    expect($titles)->toBe([
        'Demande de Yasmine Belkacem',
        'Relance à valider, '.$dunned->fresh()->number,
        'Envoyer les questions',
        'Rédiger la proposition',
        'Facture en retard, '.$unpaid->fresh()->number,
    ])
        ->and($todo['items'][2]['badge'])->toBe('En retard')
        ->and($todo['items'][2]['detail'])->toEndWith('prévu hier')
        ->and($todo['items'][3]['badge'])->toBe("Aujourd'hui")
        ->and($todo['total'])->toBe(5);

    Livewire::test(TodoToday::class)
        ->assertSee('Demande de Yasmine Belkacem')
        ->assertSee('5 éléments');
});

it('limits the list and announces the remaining items', function () {
    InboundRequest::factory()->count(DashboardTodo::LIMIT + 3)->create();

    $todo = app(DashboardTodo::class)->for($this->owner, CarbonImmutable::today());

    expect($todo['items'])->toHaveCount(DashboardTodo::LIMIT)
        ->and($todo['total'])->toBe(DashboardTodo::LIMIT + 3);

    Livewire::test(TodoToday::class)->assertSee('Et 3 autre(s)');
});

it('invites to relax when there is nothing to do', function () {
    Livewire::test(TodoToday::class)->assertSee('Rien à faire aujourd\'hui');
});

it('shows the accountant only overdue invoices, without commercial data', function () {
    InboundRequest::factory()->create(['from_name' => 'Yasmine Belkacem']);
    $unpaid = Invoice::factory()->issued()->create(['total' => '2000.00', 'payment_term_days' => 10]);
    $dunned = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 10]);
    $this->travelTo(CarbonImmutable::parse('2026-07-01 10:00', 'Africa/Algiers'));
    DunningDraft::factory()->for($dunned)->create();
    Opportunity::factory()->create(['next_action' => 'Rédiger la proposition', 'next_action_date' => '2026-07-01']);
    SalesDocument::factory()->issued()->create(['total' => '120000.00']);
    $accountant = missionOwner(accountant: true);
    $this->actingAs($accountant);

    $titles = array_column(app(DashboardTodo::class)->for($accountant, CarbonImmutable::today())['items'], 'title');

    // The dunned invoice is still listed for the accountant, who cannot see dunning drafts.
    expect($titles)->toContain('Facture en retard, '.$unpaid->fresh()->number)
        ->and($titles)->toContain('Facture en retard, '.$dunned->fresh()->number)
        ->and($titles)->not->toContain('Demande de Yasmine Belkacem')
        ->and($titles)->not->toContain('Rédiger la proposition');

    Livewire::test(MonthSummary::class)
        ->assertSee('Factures en retard')
        ->assertDontSee('Devis en attente')
        ->assertDontSee('Taux de signature');
    $this->get(Dashboard::getUrl())->assertOk()->assertDontSeeLivewire(PipelineByStage::class);
});

it('summarises the current month', function () {
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-06-02', 'amount' => '50000']);
    SalesDocument::factory()->issued()->create(['total' => '250000.00']);

    Livewire::test(MonthSummary::class)
        ->assertSee('Juin 2026')
        ->assertSee(Money::format('50000', 0))
        ->assertSee('1 paiement')
        ->assertSee('Devis en attente')
        ->assertSee(Money::format('250000', 0))
        ->assertSee('Taux de signature');
});

it('plots the collections of the twelve months, readable by a screen reader', function () {
    Payment::factory()->for($this->invoice)->create(['paid_on' => '2026-03-02', 'amount' => '200000']);

    Livewire::test(CollectionsByMonth::class)
        ->assertSee('Encaissements par mois')
        ->assertSeeInOrder(['Mars', Money::format('200000', 0), 'Avril', Money::format('0', 0)]);
});

it('shows the open pipeline stages and the weighted amount', function () {
    $stage = PipelineStage::query()->ordered()->where('is_won', false)->where('is_lost', false)->firstOrFail();
    Opportunity::factory()->create(['pipeline_stage_id' => $stage->id, 'estimated_amount' => '200000', 'probability' => 50]);

    Livewire::test(PipelineByStage::class)
        ->assertSee($stage->name)
        ->assertSee(Money::format('200000', 0))
        ->assertSee('pondéré '.Money::format('100000', 0));
});
