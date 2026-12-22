<?php

use App\Enums\ApiAbility;
use App\Exceptions\RestoreFailed;
use App\Models\Company;
use App\Models\User;
use App\Support\Api\ApiTokens;
use App\Support\Backup\BackupArchives;
use App\Support\Backup\DatabaseLoader;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\PortableDump;
use App\Support\Backup\Restorer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Config\Config;

/*
 * These tests drop and recreate every table: they cannot run inside the
 * transaction of the feature tests.
 */
beforeEach(function () {
    Storage::fake('backups');
    $this->root = storage_path('framework/testing/restore-older-'.uniqid());
    File::ensureDirectoryExists($this->root.'/private');

    config([
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'array',
        'cache.default' => 'array',
        'backup.backup.name' => 'folio',
        'backup.backup.source.files.include' => [$this->root.'/private'],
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

    // The archive is made one migration behind the code.
    $this->latest = (string) DB::table('migrations')->orderByDesc('migration')->value('migration');
    // Rolling back would not do: some migrations have no complete way down.
    $older = DB::table('migrations')->where('migration', '!=', $this->latest)->pluck('migration')->all();
    app(DatabaseLoader::class)->rebuild(['migrations' => $older]);
    // Without the model, which knows the columns of the latest migration.
    DB::table('companies')->insert(['legal_name' => 'Old SPA', 'created_at' => now(), 'updated_at' => now()]);
    app(ManualBackup::class)->run('manual-');
    $this->archive = app(BackupArchives::class)->all()[0]['id'];
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    Company::query()->update(['legal_name' => 'Current SPA']);
});

afterEach(function () {
    app()->maintenanceMode()->deactivate();
    File::delete(Restorer::markerPath());
    File::deleteDirectory($this->root);
});

it('restores an older backup, then applies the newer migrations', function () {
    app(Restorer::class)->restore($this->archive, 'owner@folio.test');

    expect(Company::query()->pluck('legal_name')->all())->toBe(['Old SPA'])
        ->and(DB::table('migrations')->where('migration', $this->latest)->exists())->toBeTrue()
        ->and(is_file(Restorer::safetyDumpPath()))->toBeFalse();
});

it('puts the current database back when the older backup cannot be loaded', function () {
    $calls = 0;
    // Built with its dependency: a partial mock skips the constructor.
    $loader = Mockery::mock(DatabaseLoader::class, [app(PortableDump::class)])->makePartial();
    // Fails on the archive, not on the way back.
    $loader->shouldReceive('verifyCounts')->andReturnUsing(function () use (&$calls): void {
        if (++$calls === 1) {
            throw new RestoreFailed('forced');
        }
    });
    $this->app->instance(DatabaseLoader::class, $loader);

    expect(fn () => app(Restorer::class)->restore($this->archive, 'owner@folio.test'))->toThrow(RestoreFailed::class);

    expect(Company::query()->pluck('legal_name')->all())->toBe(['Current SPA'])
        ->and(DB::table('migrations')->where('migration', $this->latest)->exists())->toBeTrue()
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('keeps the API tokens when the older backup cannot be loaded', function () {
    $owner = User::factory()->create();
    app(ApiTokens::class)->issue($owner, 'Other program', [ApiAbility::Companies]);
    $calls = 0;
    $loader = Mockery::mock(DatabaseLoader::class, [app(PortableDump::class)])->makePartial();
    $loader->shouldReceive('verifyCounts')->andReturnUsing(function () use (&$calls): void {
        if (++$calls === 1) {
            throw new RestoreFailed('forced');
        }
    });
    $this->app->instance(DatabaseLoader::class, $loader);

    expect(fn () => app(Restorer::class)->restore($this->archive, 'owner@folio.test'))->toThrow(RestoreFailed::class);

    expect(DB::table('api_tokens')->count())->toBe(1);
});

it('rebuilds the database after a restore killed half way', function () {
    app(Restorer::class)->writeSafetyDump();
    DB::table('companies')->delete();
    app()->maintenanceMode()->activate([]);
    File::put(Restorer::markerPath(), '1');
    touch(Restorer::markerPath(), now()->subHours(2)->getTimestamp());

    app(Restorer::class)->recover();

    expect(Company::query()->pluck('legal_name')->all())->toBe(['Current SPA'])
        ->and(is_file(Restorer::safetyDumpPath()))->toBeFalse()
        ->and(app()->isDownForMaintenance())->toBeFalse();
});
