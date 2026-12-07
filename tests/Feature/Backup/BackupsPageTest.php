<?php

use App\Filament\Pages\Settings\BackupsPage;
use App\Filament\Support\SettingsMenu;
use App\Jobs\RunManualBackup;
use App\Models\User;
use App\Support\Backup\BackupArchives;
use App\Support\Backup\ManualBackup;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Backup\Config\Config;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    Storage::fake('backups');
    Queue::fake();

    config(['backup.backup.name' => 'folio', 'backup.backup.destination.disks' => ['backups']]);
});

function backupsPageArchive(string $name, string $content = 'PK-archive'): string
{
    Storage::disk('backups')->put("folio/{$name}", $content);

    return app(BackupArchives::class)->id('backups', "folio/{$name}");
}

function backupsPageOwner(): User
{
    return User::factory()->withAppAuthentication()->create();
}

it('lists the archives, newest first, telling manual from automatic ones', function () {
    backupsPageArchive('folio-2026-11-27-01-30-00.zip');
    touch(Storage::disk('backups')->path('folio/folio-2026-11-27-01-30-00.zip'), now()->subDays(2)->getTimestamp());
    backupsPageArchive('folio-manual-2026-11-29-10-00-00.zip');
    Storage::disk('backups')->put('folio/notes.txt', 'ignored');

    $archives = app(BackupArchives::class)->all();

    expect(array_column($archives, 'name'))->toBe(['folio-manual-2026-11-29-10-00-00.zip', 'folio-2026-11-27-01-30-00.zip'])
        ->and(array_column($archives, 'manual'))->toBe([true, false]);

    $this->actingAs(backupsPageOwner());

    Livewire::test(BackupsPage::class)
        ->assertSee('folio-manual-2026-11-29-10-00-00.zip')
        ->assertSee('folio-2026-11-27-01-30-00.zip')
        ->assertDontSee('notes.txt');
});

it('shows an empty state and reports an unreachable disk', function () {
    $this->actingAs(backupsPageOwner());

    Livewire::test(BackupsPage::class)->assertSee(__('backups.empty'));

    config(['backup.backup.destination.disks' => ['missing-disk']]);

    Livewire::test(BackupsPage::class)->assertSee(__('backups.unreachable', ['disks' => 'missing-disk']));
});

it('reserves the page to the owner and lists it in the settings', function () {
    expect(SettingsMenu::classes())->toContain(BackupsPage::class);

    $this->actingAs(User::factory()->withAppAuthentication()->accountant()->create());

    expect(BackupsPage::canAccess())->toBeFalse();
    $this->get(BackupsPage::getUrl())->assertForbidden();
});

it('queues one manual backup at a time and logs the request', function () {
    $owner = backupsPageOwner();
    $this->actingAs($owner);

    Livewire::test(BackupsPage::class)
        ->callAction('runBackup')
        ->assertActionDisabled('runBackup')
        ->assertSee(__('backups.state.pending'));

    Queue::assertPushed(RunManualBackup::class, 1);
    Queue::assertPushed(fn (RunManualBackup $job): bool => $job->connection === 'backups' && $job->queue === 'backups');
    expect(app(ManualBackup::class)->request())->toBeFalse();
    Queue::assertPushed(RunManualBackup::class, 1);

    $activity = Activity::query()->where('log_name', 'compliance')->sole();
    expect($activity->event)->toBe('requested')->and($activity->causer_id)->toBe($owner->id);
});

it('runs the backup under the manual name, apart from the nightly working folder', function () {
    app(ManualBackup::class)->request();
    $nightly = config('backup.backup.temporary_directory');
    $seen = [];

    Artisan::shouldReceive('call')->once()->andReturnUsing(function (string $command, array $options) use (&$seen): int {
        $seen = [$command, $options['--filename'], config('backup.backup.temporary_directory')];

        return 0;
    });

    app()->call([new RunManualBackup, 'handle']);

    expect($seen[0])->toBe('backup:run')
        ->and($seen[1])->toMatch('/^manual-\d{4}(-\d{2}){5}\.zip$/')
        ->and($seen[2])->not->toBe($nightly)
        ->and(config('backup.backup.temporary_directory'))->toBe($nightly)
        ->and(app(ManualBackup::class)->state())->toBeNull();
});

it('shows a failed backup and allows a new attempt', function () {
    app(ManualBackup::class)->request();
    Artisan::shouldReceive('call')->once()->andReturn(1);

    app()->call([new RunManualBackup, 'handle']);

    expect(app(ManualBackup::class)->state())->toBe(ManualBackup::FAILED);

    $this->actingAs(backupsPageOwner());

    Livewire::test(BackupsPage::class)
        ->assertSee(__('backups.state.failed'))
        ->assertActionEnabled('runBackup');
});

it('marks the backup as failed when the worker gives up on the job', function () {
    app(ManualBackup::class)->request();

    (new RunManualBackup)->failed(new RuntimeException('timeout'));

    expect(app(ManualBackup::class)->state())->toBe(ManualBackup::FAILED);
});

it('drains the backup queue in the background with a long enough retry delay', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:work backups'));

    expect($event)->not->toBeNull()
        ->and($event->runInBackground)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and(config('queue.connections.backups.retry_after'))->toBeGreaterThan((new RunManualBackup)->timeout);
});

it('asks for the password before giving a signed download link, and logs it', function () {
    $id = backupsPageArchive('folio-2026-11-29-01-30-00.zip');
    $owner = backupsPageOwner();
    $this->actingAs($owner);

    Livewire::test(BackupsPage::class)
        ->callAction('download', ['current_password' => 'wrong'], ['archive' => $id])
        ->assertHasFormErrors(['current_password']);

    expect(Activity::query()->where('log_name', 'compliance')->exists())->toBeFalse();

    Livewire::test(BackupsPage::class)
        ->callAction('download', ['current_password' => 'password'], ['archive' => $id])
        ->assertHasNoFormErrors()
        ->assertRedirectContains('/backups/');

    $activity = Activity::query()->where('log_name', 'compliance')->sole();
    expect($activity->event)->toBe('exported')
        ->and($activity->properties->get('archive'))->toBe('folio-2026-11-29-01-30-00.zip');
});

it('streams the archive through the signed link and keeps it', function () {
    $id = backupsPageArchive('folio-2026-11-29-01-30-00.zip');
    $owner = backupsPageOwner();

    $response = $this->actingAs($owner)->get(app(BackupArchives::class)->downloadUrl($id, $owner))
        ->assertOk()
        ->assertDownload('folio-2026-11-29-01-30-00.zip')
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->streamedContent())->toBe('PK-archive')
        ->and(Storage::disk('backups')->exists('folio/folio-2026-11-29-01-30-00.zip'))->toBeTrue();
});

it('refuses the link unsigned, expired, to another account, or for an unknown archive', function () {
    $id = backupsPageArchive('folio-2026-11-29-01-30-00.zip');
    $owner = backupsPageOwner();
    $url = app(BackupArchives::class)->downloadUrl($id, $owner);

    $this->get($url)->assertRedirect();
    $this->actingAs(backupsPageOwner())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->withAppAuthentication()->accountant()->create())->get($url)->assertForbidden();
    $this->actingAs($owner)->get(route('backups.download', ['archive' => $id, 'user' => $owner->id]))->assertForbidden();
    $this->actingAs($owner)->get(URL::temporarySignedRoute('backups.download', now()->addMinute(), [
        'archive' => str_repeat('0', 64), 'user' => $owner->id,
    ]))->assertNotFound();

    $this->travel(BackupArchives::LINK_MINUTES + 1)->minutes();
    $this->actingAs($owner)->get($url)->assertForbidden();
});

it('lists the archive of a real manual run as manual', function () {
    $root = storage_path('framework/testing/backup-manual-'.uniqid());
    File::ensureDirectoryExists($root.'/private');
    File::put($root.'/private/proof.pdf', '%PDF-1.4');

    config([
        'backup.backup.source.files.include' => [$root.'/private'],
        'backup.backup.source.files.relative_path' => $root,
        'backup.backup.source.databases' => [],
        'backup.backup.password' => 'test-password',
        'backup.backup.tries' => 1,
        'backup.notifications.notifications' => array_map(fn (): array => [], config('backup.notifications.notifications')),
    ]);
    Config::rebind();

    try {
        app()->call([new RunManualBackup, 'handle']);

        $archives = app(BackupArchives::class)->all();

        expect($archives)->toHaveCount(1)
            ->and($archives[0]['name'])->toMatch('/^folio-manual-\d{4}(-\d{2}){5}\.zip$/')
            ->and($archives[0]['manual'])->toBeTrue();
    } finally {
        File::deleteDirectory($root);
    }
});
