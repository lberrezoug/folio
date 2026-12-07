<?php

use App\Exceptions\RestoreFailed;
use App\Filament\Pages\Settings\BackupsPage;
use App\Jobs\RunRestore;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Backup\BackupArchives;
use App\Support\Backup\DatabaseLoader;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\Restorer;
use App\Support\Backup\RestoreState;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use Spatie\Activitylog\Models\Activity;
use Spatie\Backup\Config\Config;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('backups');

    $this->root = storage_path('framework/testing/restore-page-'.uniqid());
    $this->private = $this->root.'/private';
    File::ensureDirectoryExists($this->private.'/payment-proofs');
    File::put($this->private.'/payment-proofs/proof.pdf', '%PDF-1.4 original');

    config([
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'array',
        'backup.backup.name' => 'folio',
        'backup.backup.source.files.include' => [$this->private],
        'backup.backup.source.files.exclude' => [],
        'backup.backup.source.files.relative_path' => $this->root,
        'backup.backup.source.databases' => [],
        'backup.backup.destination.disks' => ['backups'],
        'backup.backup.temporary_directory' => $this->root.'/tmp',
        'backup.backup.password' => 'test-password',
        'backup.backup.tries' => 1,
        'backup.notifications.notifications' => array_map(fn (): array => [], config('backup.notifications.notifications')),
    ]);
    Config::rebind();

    $this->company = Company::factory()->create(['legal_name' => 'Before SPA', 'nif' => '000116001234567']);
    $this->invoice = Invoice::factory()->for($this->company)->issued()->create(['total' => '1500.50']);
});

afterEach(function () {
    app()->maintenanceMode()->deactivate();
    File::delete(Restorer::markerPath());
    File::deleteDirectory($this->root);
});

/** Real backup of the current state; returns the identifier of the archive. */
function restoreBackupNow(): string
{
    app(ManualBackup::class)->run('manual-');

    return app(BackupArchives::class)->all()[0]['id'];
}

/** Changes made after the backup: they must disappear with the restore. */
function restoreLaterChanges(object $test): Invoice
{
    $test->company->update(['legal_name' => 'After SPA']);
    Contact::factory()->for($test->company)->create();
    File::put($test->private.'/payment-proofs/proof.pdf', '%PDF-1.4 changed');
    File::put($test->private.'/payment-proofs/later.pdf', '%PDF-1.4 later');

    $later = Invoice::factory()->for($test->company)->issued()->create(['total' => '99.00']);
    Payment::factory()->for($later)->create(['amount' => '99.00']);

    return $later->fresh();
}

it('lists what a restore would lose', function () {
    $id = restoreBackupNow();
    $later = restoreLaterChanges($this);

    $preview = app(Restorer::class)->preview($id);

    expect($preview['documents'])->toBe([$later->number])
        ->and($preview['payments'])->toBe(1);
});

it('puts the database and the files back as they were, and logs it', function () {
    $id = restoreBackupNow();
    restoreLaterChanges($this);
    DB::table('sessions')->insert(['id' => 'abc', 'payload' => '', 'last_activity' => time()]);

    app(Restorer::class)->restore($id, 'owner@folio.test');

    expect($this->company->fresh()->legal_name)->toBe('Before SPA')
        ->and($this->company->fresh()->nif)->toBe('000116001234567')
        ->and(Invoice::query()->pluck('number')->all())->toBe([$this->invoice->fresh()->number])
        ->and(Contact::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(File::get($this->private.'/payment-proofs/proof.pdf'))->toBe('%PDF-1.4 original')
        ->and(File::exists($this->private.'/payment-proofs/later.pdf'))->toBeFalse()
        ->and(app()->isDownForMaintenance())->toBeFalse();

    $activity = Activity::query()->where('event', 'restored')->sole();
    expect($activity->properties->get('requested_by'))->toBe('owner@folio.test');
});

it('takes a safety backup before touching anything, and keeps the replaced files', function () {
    $id = restoreBackupNow();
    restoreLaterChanges($this);

    app(Restorer::class)->restore($id, 'owner@folio.test');

    $names = array_column(app(BackupArchives::class)->all(), 'name');
    $kept = File::glob($this->root.'/private.before-restore-*');

    expect(collect($names)->contains(fn (string $name): bool => str_starts_with($name, 'folio-before-restore-')))->toBeTrue()
        ->and($kept)->toHaveCount(1)
        ->and(File::exists($kept[0].'/payment-proofs/later.pdf'))->toBeTrue();
});

it('changes nothing when the archive cannot be opened', function () {
    $id = restoreBackupNow();
    restoreLaterChanges($this);
    config(['backup.backup.password' => 'another-password']);

    expect(fn () => app(Restorer::class)->restore($id, 'owner@folio.test'))->toThrow(RuntimeException::class);

    expect($this->company->fresh()->legal_name)->toBe('After SPA')
        ->and(File::exists($this->private.'/payment-proofs/later.pdf'))->toBeTrue()
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(BackupArchives::class)->all())->toHaveCount(1);
});

it('changes nothing when the safety backup fails', function () {
    $id = restoreBackupNow();
    restoreLaterChanges($this);
    $this->mock(ManualBackup::class)->shouldReceive('run')->once()->andReturn(false);

    expect(fn () => app(Restorer::class)->restore($id, 'owner@folio.test'))->toThrow(RuntimeException::class);

    expect($this->company->fresh()->legal_name)->toBe('After SPA')
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('rolls the database back when the loaded data does not match the archive', function () {
    $id = restoreBackupNow();
    restoreLaterChanges($this);
    // The check made after loading fails, inside the transaction.
    $this->partialMock(DatabaseLoader::class, function (MockInterface $mock): void {
        $mock->shouldReceive('verifyTotals')->once()->andThrow(new RestoreFailed('forced'));
    });

    expect(fn () => app(Restorer::class)->restore($id, 'owner@folio.test'))->toThrow(Exception::class);

    expect($this->company->fresh()->legal_name)->toBe('After SPA')
        ->and(Invoice::query()->count())->toBe(2)
        ->and(File::exists($this->private.'/payment-proofs/later.pdf'))->toBeTrue()
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('lifts a maintenance mode left behind by an interrupted restore', function () {
    app()->maintenanceMode()->activate([]);
    File::put(Restorer::markerPath(), '1');
    touch(Restorer::markerPath(), now()->subHours(2)->getTimestamp());

    app(Restorer::class)->recover();

    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(RestoreState::class)->current()['state'])->toBe(RestoreState::FAILED);

    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => $event->description === 'folio:recover-restore');

    expect($event?->evenInMaintenanceMode)->toBeTrue();
});

it('requires the password, the confirmation word and the acknowledgement of the losses', function () {
    $id = restoreBackupNow();
    restoreLaterChanges($this);
    Queue::fake();
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $good = ['current_password' => 'password', 'confirmation' => __('backups.restore.word'), 'accept_losses' => true];

    foreach (['current_password' => 'wrong', 'confirmation' => 'yes', 'accept_losses' => false] as $field => $value) {
        Livewire::test(BackupsPage::class)
            ->callAction('restore', [...$good, $field => $value], ['archive' => $id])
            ->assertHasFormErrors([$field]);
    }

    Queue::assertNothingPushed();

    Livewire::test(BackupsPage::class)
        ->callAction('restore', $good, ['archive' => $id])
        ->assertHasNoFormErrors();

    Queue::assertPushed(RunRestore::class, 1);
    expect(app(RestoreState::class)->current()['state'])->toBe(RestoreState::PENDING)
        ->and(app(ManualBackup::class)->request())->toBeFalse();
});

it('records the outcome of the restore job', function () {
    $id = restoreBackupNow();
    config(['backup.backup.password' => 'another-password']);

    app()->call([new RunRestore($id, 'owner@folio.test'), 'handle']);

    $state = app(RestoreState::class)->current();
    expect($state['state'])->toBe(RestoreState::FAILED)->and($state['message'])->not->toBe('');
});
