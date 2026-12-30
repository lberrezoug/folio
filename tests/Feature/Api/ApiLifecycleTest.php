<?php

use App\Exceptions\RestoreFailed;
use App\Models\ApiToken;
use App\Models\Company;
use App\Settings\ApiSettings;
use App\Support\Backup\BackupArchives;
use App\Support\Backup\DatabaseLoader;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\PortableDump;
use App\Support\Backup\Restorer;
use App\Support\Compliance\FullDataExport;
use App\Support\Data\DataReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Config\Config;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    Storage::fake('backups');
    $this->root = storage_path('framework/testing/api-restore-'.uniqid());
    File::ensureDirectoryExists($this->root.'/private');

    config([
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'array',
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
    apiEnable();
});

afterEach(function () {
    app()->maintenanceMode()->deactivate();
    File::delete(Restorer::markerPath());
    File::delete(config('folio.api.seal_path'));
    File::deleteDirectory($this->root);
});

it('leaves the tokens out of the portable dump', function () {
    apiToken();
    $path = $this->root.'/dump.json';

    app(PortableDump::class)->write($path);

    expect(array_keys(json_decode(File::get($path), true)['tables']))->not->toContain('api_tokens');
});

it('destroys the tokens and turns the API off when a backup is restored', function () {
    [, $plain] = apiToken();
    app(ManualBackup::class)->run('manual-');
    $dataset = app(ApiSettings::class)->dataset_id;

    app(Restorer::class)->restore(app(BackupArchives::class)->all()[0]['id'], 'owner@folio.test');

    $settings = app(ApiSettings::class)->refresh();
    expect(ApiToken::query()->count())->toBe(0)
        ->and(File::exists(config('folio.api.seal_path')))->toBeFalse()
        ->and($settings->enabled)->toBeFalse()
        ->and($settings->dataset_id)->not->toBe($dataset);

    apiEnable();
    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
});

it('does the same on a data reset', function () {
    apiToken();
    Company::factory()->create(['api_sharing' => 'always'])->delete();
    $dataset = app(ApiSettings::class)->dataset_id;

    app(DataReset::class)->run(false, 'owner@folio.test');

    $settings = app(ApiSettings::class)->refresh();
    expect(ApiToken::query()->count())->toBe(0)
        ->and(DB::table('api_removals')->count())->toBe(0)
        ->and(File::exists(config('folio.api.seal_path')))->toBeFalse()
        ->and($settings->enabled)->toBeFalse()
        ->and($settings->dataset_id)->not->toBe($dataset);
});

it('keeps the tokens out of the full export', function () {
    [$token] = apiToken();
    $export = app(FullDataExport::class);

    foreach (array_keys($export->datasets()) as $dataset) {
        expect(json_encode($export->rows($dataset)))->not->toContain($token->token_hash);
    }
});

it('keeps the tokens working when a restore fails', function () {
    [, $plain] = apiToken();
    app(ManualBackup::class)->run('manual-');
    $archive = app(BackupArchives::class)->all()[0]['id'];
    // Fails while the archive is being loaded.
    $loader = Mockery::mock(DatabaseLoader::class, [app(PortableDump::class)])->makePartial();
    $loader->shouldReceive('verifyEncrypted')->andThrow(new RestoreFailed('forced'));
    $this->app->instance(DatabaseLoader::class, $loader);

    expect(fn () => app(Restorer::class)->restore($archive, 'owner@folio.test'))->toThrow(RestoreFailed::class);

    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();
});

it('has a command to close the API after a database loaded by hand', function () {
    apiToken();
    $dataset = app(ApiSettings::class)->dataset_id;

    $this->artisan('folio:api:reset')->assertSuccessful();

    $settings = app(ApiSettings::class)->refresh();
    expect(ApiToken::query()->count())->toBe(0)
        ->and(File::exists(config('folio.api.seal_path')))->toBeFalse()
        ->and($settings->enabled)->toBeFalse()
        ->and($settings->dataset_id)->not->toBe($dataset);
});

it('runs on a disk of its own, never on the private files of this instance', function () {
    expect(Storage::disk('local')->path(''))->toStartWith(storage_path('framework/testing'));
});
