<?php

use App\Enums\Area;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use Livewire\Livewire;
use PHPUnit\Framework\AssertionFailedError;
use Spatie\Activitylog\Models\Activity;

it('keeps the export and the erasure of personal data with the owner', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create());
    $contact = Contact::factory()->create();

    $page = Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()]);

    foreach (['exportJson', 'exportPdf', 'anonymize'] as $name) {
        // The action is not available to this role: a call from the page is refused.
        try {
            $page->callAction($name, ['current_password' => 'password']);
            $this->fail("{$name} was available");
        } catch (AssertionFailedError $e) {
            expect($e->getMessage())->toContain('visible');
        }
    }

    expect(Activity::query()->where('log_name', 'compliance')->count())->toBe(0)
        ->and($contact->fresh()->isAnonymized())->toBeFalse();
})->with(['sales']);

it('still lets the owner export the data of a contact', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $contact = Contact::factory()->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->callAction('exportJson', ['current_password' => 'password'])
        ->assertFileDownloaded();
});

it('hides security and settings entries of the log from the read-only administrator', function () {
    $crm = Activity::query()->create(['log_name' => 'crm', 'description' => 'crm entry']);
    $security = Activity::query()->create(['log_name' => 'security', 'description' => 'security entry']);
    $settings = Activity::query()->create(['log_name' => 'settings', 'description' => 'settings entry']);

    $this->actingAs(User::factory()->readOnlyAdmin()->create());
    Livewire::test(ListActivities::class)
        ->assertCanSeeTableRecords([$crm])
        ->assertCanNotSeeTableRecords([$security, $settings]);

    $this->actingAs(User::factory()->create());
    Livewire::test(ListActivities::class)->assertCanSeeTableRecords([$crm, $security, $settings]);
});

it('gives no access at all to a deactivated account', function () {
    $user = User::factory()->create(['disabled_at' => now()]);

    foreach (Area::cases() as $area) {
        expect($user->canView($area))->toBeFalse($area->value);
    }
});

it('hides the payment behaviour of companies from roles without accounting', function () {
    $company = Company::factory()->create(['observed_payment_days' => 42]);

    $this->actingAs(User::factory()->sales()->create());
    Livewire::test(ListCompanies::class)->assertTableColumnHidden('observed_payment_days');

    $this->actingAs(User::factory()->readOnlyAdmin()->create());
    Livewire::test(ListCompanies::class)->assertTableColumnVisible('observed_payment_days');

    expect($company->observed_payment_days)->toBe(42);
});
