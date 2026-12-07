<?php

use App\Filament\Pages\Settings\DataPage;
use App\Filament\Support\SettingsMenu;
use App\Jobs\RunDataReset;
use App\Models\Company;
use App\Models\Interaction;
use App\Models\Invoice;
use App\Models\PipelineStage;
use App\Models\Service;
use App\Models\Template;
use App\Models\User;
use App\Settings\DocumentSettings;
use App\Settings\IdentitySettings;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\Restorer;
use App\Support\Backup\RestoreState;
use App\Support\Data\DataReset;
use App\Support\Data\DemoData;
use App\Support\Data\ResetState;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('local');
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    $this->owner = User::factory()->withAppAuthentication()->create();
    $this->actingAs($this->owner);
});

afterEach(fn () => app()->maintenanceMode()->deactivate());

/** The safety backup is covered by the backup tests: only its call matters here. */
function resetFakeBackup(bool $succeeds = true): void
{
    $backup = Mockery::mock(ManualBackup::class);
    $backup->shouldReceive('run')->once()->with(DataReset::SAFETY_PREFIX)->andReturn($succeeds);
    $backup->shouldReceive('state')->andReturn(null);
    app()->instance(ManualBackup::class, $backup);
}

it('loads demo data in production, without touching accounts or settings', function () {
    $this->app->detectEnvironment(fn (): string => 'production');
    $identity = app(IdentitySettings::class)->toArray();

    app(DemoData::class)->load();

    expect(Company::query()->count())->toBe(4)
        ->and(Invoice::query()->whereNotNull('number')->count())->toBe(6)
        ->and(DB::table('payments')->count())->toBe(3)
        ->and(DB::table('credit_notes')->count())->toBe(1)
        ->and(DB::table('documents')->count())->toBe(1)
        ->and(DB::table('missions')->count())->toBe(1)
        ->and(DB::table('mission_sheets')->count())->toBe(2)
        ->and(DB::table('intervention_reports')->count())->toBe(1)
        ->and(Interaction::query()->whereNotNull('minutes')->count())->toBe(1)
        ->and(User::query()->count())->toBe(1)
        ->and(app(IdentitySettings::class)->refresh()->toArray())->toBe($identity)
        // Dates stay in the year of their number.
        ->and(Invoice::query()->whereNotNull('issued_on')->get()->every(fn (Invoice $invoice): bool => $invoice->issued_on->isCurrentYear()))->toBeTrue();
});

it('keeps demo dates in the current year early in January', function () {
    $this->travelTo(now()->addYear()->startOfYear()->addDays(2));

    app(DemoData::class)->load();

    expect(Invoice::query()->whereNotNull('issued_on')->get()->every(fn (Invoice $invoice): bool => $invoice->issued_on->isCurrentYear()))->toBeTrue()
        ->and(DB::table('payments')->where('paid_on', '>', now()->endOfDay())->exists())->toBeFalse();
});

it('offers the demo only on an empty database', function () {
    expect(app(DemoData::class)->isAvailable())->toBeTrue();

    Company::factory()->create();

    expect(app(DemoData::class)->isAvailable())->toBeFalse()
        ->and(fn () => app(DemoData::class)->load())->toThrow(RuntimeException::class);

    Livewire::test(DataPage::class)->assertActionDisabled('loadDemo');
});

it('loads the demo from the page and logs it', function () {
    Livewire::test(DataPage::class)->callAction('loadDemo')->assertActionDisabled('loadDemo');

    expect(Company::query()->count())->toBe(4)
        ->and(Activity::query()->where('event', 'demo loaded')->sole()->causer_id)->toBe($this->owner->id);
});

it('classifies every table as erased or kept', function () {
    $known = [...DataReset::ERASED, ...DataReset::CATALOGUE, ...DataReset::KEPT];

    expect(array_values(array_diff(Schema::getTableListing(schemaQualified: false), $known)))->toBe([]);
});

it('erases business data, files and numbering, and keeps the rest', function (bool $catalogue) {
    app(DemoData::class)->load();
    $disk = Storage::disk('local');

    foreach (['payment-proofs/a.pdf', 'signed-quotes/b.pdf', 'documents/1/c.pdf', 'terms/copy.pdf', 'terms/own.pdf', 'branding/logo.png'] as $file) {
        $disk->put($file, 'x');
    }

    $settings = app(DocumentSettings::class);
    $settings->terms_file_path = 'terms/own.pdf';
    $settings->save();
    $kept = [User::query()->count(), Template::query()->count(), PipelineStage::query()->count(), Activity::query()->count()];
    $services = Service::query()->count();
    resetFakeBackup();

    app(DataReset::class)->run($catalogue, 'owner@folio.test');

    foreach (DataReset::ERASED as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }

    expect(Service::query()->count())->toBe($catalogue ? 0 : $services)
        ->and([User::query()->count(), Template::query()->count(), PipelineStage::query()->count()])->toBe(array_slice($kept, 0, 3))
        ->and(Activity::query()->count())->toBe($kept[3] + 1)
        ->and(Activity::query()->where('event', 'data reset')->exists())->toBeTrue()
        ->and($disk->allFiles())->toEqualCanonicalizing(['terms/own.pdf', 'branding/logo.png'])
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(DemoData::class)->isAvailable())->toBeTrue();
})->with(['keeping the catalogue' => false, 'with the catalogue' => true]);

it('erases nothing when the safety backup fails', function () {
    app(DemoData::class)->load();
    Storage::disk('local')->put('payment-proofs/a.pdf', 'x');
    resetFakeBackup(false);

    expect(fn () => app(DataReset::class)->run(true, 'x'))->toThrow(RuntimeException::class);

    expect(Company::query()->count())->toBe(4)
        ->and(Storage::disk('local')->exists('payment-proofs/a.pdf'))->toBeTrue()
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('requires the acknowledgement, the word and the password before queuing the reset', function () {
    Queue::fake();
    $good = ['acknowledge' => true, 'confirmation' => __('data.reset.word'), 'current_password' => 'password', 'catalogue' => true];

    foreach (['acknowledge' => false, 'confirmation' => 'no', 'current_password' => 'wrong'] as $field => $value) {
        Livewire::test(DataPage::class)->callAction('reset', [...$good, $field => $value])->assertHasFormErrors([$field]);
    }

    Queue::assertNothingPushed();

    Livewire::test(DataPage::class)->callAction('reset', $good)->assertHasNoFormErrors()->assertActionDisabled('reset');

    Queue::assertPushed(RunDataReset::class, fn (RunDataReset $job): bool => $job->catalogue && $job->connection === 'backups');
    expect(app(ResetState::class)->isPending())->toBeTrue()
        ->and(app(ManualBackup::class)->request())->toBeFalse();
});

it('records the outcome of the reset job', function () {
    resetFakeBackup(false);

    app()->call([new RunDataReset(false, 'x'), 'handle']);

    expect(app(ResetState::class)->current()['state'])->toBe(ResetState::FAILED);
});

it('reserves the page to the owner and lists it in the settings', function () {
    expect(SettingsMenu::classes())->toContain(DataPage::class);

    $this->actingAs(User::factory()->withAppAuthentication()->accountant()->create());

    $this->get(DataPage::getUrl())->assertForbidden();
});

it('reports a reset killed half way and lifts maintenance', function () {
    app(ResetState::class)->set(ResetState::PENDING);
    app()->maintenanceMode()->activate([]);
    File::put(Restorer::markerPath(), '1');
    touch(Restorer::markerPath(), now()->subHours(2)->getTimestamp());

    app(Restorer::class)->recover();

    expect(app(ResetState::class)->current()['state'])->toBe(ResetState::FAILED)
        ->and(app(RestoreState::class)->current())->toBeNull()
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('places each demo opportunity in its pipeline stage', function () {
    app(DemoData::class)->load();

    $stages = DB::table('opportunities')
        ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.pipeline_stage_id')
        ->pluck('pipeline_stages.name', 'opportunities.title');

    expect($stages['Soirée de fin d\'année des hôtels'])->toBe('Contacté')
        ->and($stages['Séminaire annuel'])->toBe('Proposition envoyée');
});

it('writes the demo in the language of the person who loads it', function (string $locale, string $service, string $title) {
    app()->setLocale($locale);

    app(DemoData::class)->load();

    expect(Service::query()->pluck('name'))->toContain($service)
        ->and(DB::table('documents')->value('title'))->toBe($title)
        ->and(Company::query()->distinct()->pluck('locale')->all())->toBe([$locale]);
})->with([
    'French' => ['fr', 'Coordination sur place (journée)', 'Proposition — Séminaire annuel'],
    'English' => ['en', 'On-site coordination (day)', 'Proposal — Annual seminar'],
]);
