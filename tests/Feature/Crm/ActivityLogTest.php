<?php

use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

function lastActivityFor(object $model): Activity
{
    return Activity::query()
        ->where('subject_type', $model->getMorphClass())
        ->where('subject_id', $model->getKey())
        ->latest('id')
        ->firstOrFail();
}

function rawActivity(Activity $activity): string
{
    return (string) json_encode($activity->getAttributes(), JSON_UNESCAPED_UNICODE);
}

it('logs creation, modification and deletion with the author', function () {
    $owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($owner);

    $company = Company::factory()->create(['legal_name' => 'Alpha']);
    expect(lastActivityFor($company))
        ->description->toBe('Création')
        ->log_name->toBe('crm')
        ->causer_id->toBe($owner->id);

    $company->update(['legal_name' => 'Beta']);
    $updated = lastActivityFor($company);
    expect($updated->description)->toBe('Modification')
        ->and($updated->attribute_changes->get('attributes'))->toBe(['legal_name' => 'Beta'])
        ->and($updated->attribute_changes->get('old'))->toBe(['legal_name' => 'Alpha']);

    $company->delete();
    expect(lastActivityFor($company)->description)->toBe('Suppression');
});

it('never copies an encrypted field in clear text into the log', function (string $factory, array $sensitive) {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $model = $factory::factory()->create($sensitive);
    $created = lastActivityFor($model);

    expect($created->attribute_changes->get('champs_chiffres'))->toEqualCanonicalizing(array_keys($sensitive));
    foreach ($sensitive as $value) {
        expect(rawActivity($created))->not->toContain($value);
    }

    $changed = array_map(fn (string $value): string => $value.'9', $sensitive);
    $model->update($changed);
    $updated = lastActivityFor($model);

    expect($updated->description)->toBe('Modification')
        ->and($updated->attribute_changes->get('champs_chiffres'))->toEqualCanonicalizing(array_keys($sensitive));
    foreach ([...$sensitive, ...$changed] as $value) {
        expect(rawActivity($updated))->not->toContain($value);
    }
})->with([
    'company' => [Company::class, ['nif' => '000116001234567', 'notes' => 'Budget confidentiel']],
    'contact' => [Contact::class, ['email' => 'secret@example.dz', 'phone' => '0550998877']],
    'interaction' => [Interaction::class, ['summary' => 'Compte rendu confidentiel']],
]);

it('also logs opportunities and pipeline stages', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    $opportunity = Opportunity::factory()->create();
    $stage = PipelineStage::factory()->create();

    expect(lastActivityFor($opportunity)->description)->toBe('Création')
        ->and(lastActivityFor($stage)->description)->toBe('Création');
});

it('closes the log to the accountant', function () {
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create());

    $this->get(ActivityResource::getUrl())->assertForbidden();
});

it('shows the log to the owner, without write action', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $company = Company::factory()->create(['legal_name' => 'Gamma']);
    $activity = lastActivityFor($company);

    $this->get(ActivityResource::getUrl())->assertOk()->assertSee('Création');

    Livewire::test(ListActivities::class)
        ->assertCanSeeTableRecords([$activity])
        ->assertTableActionVisible(ViewAction::class, $activity)
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');

    expect(ActivityResource::canCreate())->toBeFalse()
        ->and(ActivityResource::canEdit($activity))->toBeFalse()
        ->and(ActivityResource::canDelete($activity))->toBeFalse();
});
