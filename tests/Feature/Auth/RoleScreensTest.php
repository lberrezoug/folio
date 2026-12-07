<?php

use App\Enums\Role;
use App\Filament\Pages\PipelineBoard;
use App\Filament\Pages\RevenueBookPage;
use App\Filament\Pages\Settings\BackupsPage;
use App\Filament\Pages\Settings\DataExportPage;
use App\Filament\Pages\Settings\DataPage;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\DunningDrafts\DunningDraftResource;
use App\Filament\Resources\Interactions\InteractionResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Missions\MissionResource;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\ProcessingActivities\ProcessingActivityResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Filament\Resources\Services\ServiceResource;
use App\Filament\Resources\Templates\TemplateResource;
use App\Filament\Resources\UserInvitations\UserInvitationResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Widgets\CeilingGauge;
use App\Filament\Widgets\CollectionsByMonth;
use App\Filament\Widgets\MonthSummary;
use App\Filament\Widgets\PipelineByStage;
use App\Models\User;
use App\Support\DashboardTodo;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Screens each role reaches by URL, following the access matrix of Role::access(). A forged URL is the
 * first thing to try against a role: every list below is checked over HTTP, not only through policies.
 */

function screenUser(Role $role, bool $invoicing = false): User
{
    $user = User::factory()->withAppAuthentication()->create(['can_invoice' => $invoicing]);
    $user->forceFill(['role' => $role])->save();

    return $user;
}

/**
 * @return array<string, Closure(): string>
 */
function roleScreens(): array
{
    return [
        'companies' => fn () => CompanyResource::getUrl('index'),
        'contacts' => fn () => ContactResource::getUrl('index'),
        'exchanges' => fn () => InteractionResource::getUrl('index'),
        'opportunities' => fn () => OpportunityResource::getUrl('index'),
        'pipeline' => fn () => PipelineBoard::getUrl(),
        'quotes' => fn () => QuoteResource::getUrl('index'),
        'contracts' => fn () => ContractResource::getUrl('index'),
        'missions' => fn () => MissionResource::getUrl('index'),
        'services' => fn () => ServiceResource::getUrl('index'),
        'templates' => fn () => TemplateResource::getUrl('index'),
        'invoices' => fn () => InvoiceResource::getUrl('index'),
        'payments' => fn () => PaymentResource::getUrl('index'),
        'revenue book' => fn () => RevenueBookPage::getUrl(),
        'dunning' => fn () => DunningDraftResource::getUrl('index'),
        'activity log' => fn () => ActivityResource::getUrl('index'),
        'processing register' => fn () => ProcessingActivityResource::getUrl('index'),
        'identity settings' => fn () => ManageIdentity::getUrl(),
        'backups' => fn () => BackupsPage::getUrl(),
        'data' => fn () => DataPage::getUrl(),
        'data export' => fn () => DataExportPage::getUrl(),
        'users' => fn () => UserResource::getUrl('index'),
        'invitations' => fn () => UserInvitationResource::getUrl('index'),
    ];
}

/**
 * @param  list<string>  $open
 */
function assertScreens(User $user, array $open): void
{
    foreach (roleScreens() as $name => $url) {
        $status = test()->actingAs($user)->get($url())->status();

        expect($status)->toBe(in_array($name, $open, true) ? 200 : 403, "{$name} for {$user->role->value}");
    }
}

it('opens to sales the CRM, quotes and a read view of missions and the catalogue only', function () {
    assertScreens(screenUser(Role::Sales), [
        'companies', 'contacts', 'exchanges', 'opportunities', 'pipeline', 'quotes', 'contracts',
        'missions', 'services', 'templates',
    ]);
});

it('adds invoices, payments, dunning and the revenue book to sales with the invoicing box', function () {
    assertScreens(screenUser(Role::Sales, invoicing: true), [
        'companies', 'contacts', 'exchanges', 'opportunities', 'pipeline', 'quotes', 'contracts',
        'missions', 'services', 'templates', 'invoices', 'payments', 'revenue book', 'dunning',
    ]);
});

it('opens everything but settings, data and accounts to the read-only administrator', function () {
    assertScreens(screenUser(Role::ReadOnlyAdmin), [
        'companies', 'contacts', 'exchanges', 'opportunities', 'pipeline', 'quotes', 'contracts',
        'missions', 'services', 'templates', 'invoices', 'payments', 'revenue book', 'activity log',
    ]);
});

it('keeps the accountant on accounting records', function () {
    assertScreens(screenUser(Role::Accountant), ['invoices', 'payments', 'revenue book']);
});

it('shows the money widgets only to the roles that see accounting', function (Role $role, bool $invoicing, bool $money) {
    $this->actingAs(screenUser($role, $invoicing));

    expect(CeilingGauge::canView())->toBe($money)
        ->and(CollectionsByMonth::canView())->toBe($money)
        ->and(MonthSummary::canView())->toBeTrue()
        ->and(PipelineByStage::canView())->toBe($role !== Role::Accountant);
})->with([
    'sales' => [Role::Sales, false, false],
    'sales with the box' => [Role::Sales, true, true],
    'read-only administrator' => [Role::ReadOnlyAdmin, false, true],
]);

it('hides collected amounts and tax deadlines from sales on the dashboard', function () {
    $this->actingAs(screenUser(Role::Sales));

    Livewire::test(MonthSummary::class)
        ->assertDontSee(__('dashboard.month.collected'))
        ->assertSee(__('dashboard.month.pending_quotes'));

    expect(app(DashboardTodo::class)->for(auth()->user(), CarbonImmutable::parse('2026-01-15'))['items'])
        ->each(fn ($item) => $item->icon->not->toBe('folio-calendar'));
});
