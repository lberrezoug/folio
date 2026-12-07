<?php

use App\Listeners\AddPortableDumpToBackup;
use App\Models\Company;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Events\BackupManifestWasCreated;
use Spatie\Backup\Tasks\Backup\Manifest;

beforeEach(function () {
    $this->root = str_replace('/', DIRECTORY_SEPARATOR, storage_path('framework/testing/backup-run-'.uniqid()));
    File::ensureDirectoryExists($this->root.'/private/payment-proofs');
    File::put($this->root.'/private/payment-proofs/preuve.pdf', '%PDF-1.4 preuve');

    Storage::fake('backups');

    config([
        'backup.backup.source.files.include' => [$this->root.DIRECTORY_SEPARATOR.'private'],
        'backup.backup.source.files.exclude' => [],
        'backup.backup.source.files.relative_path' => $this->root,
        'backup.backup.destination.disks' => ['backups'],
        'backup.backup.temporary_directory' => $this->root.'/tmp',
        'backup.backup.password' => 'mot-de-passe-de-test',
        'backup.backup.tries' => 1,
    ]);

    // spatie/laravel-backup freezes its configuration on first use: reload it.
    Config::rebind();
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('produces an AES-256 encrypted archive with the portable dump and the private files', function () {
    Company::factory()->create();

    $exitCode = Artisan::call('backup:run', ['--only-files' => true, '--disable-notifications' => true]);

    $archives = Storage::disk('backups')->allFiles();
    expect($exitCode)->toBe(0)->and($archives)->toHaveCount(1);

    $zip = new ZipArchive;
    $zip->open(Storage::disk('backups')->path($archives[0]));

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        // On Windows, ZipArchive keeps the "\" of the source path.
        $names[] = str_replace('\\', '/', $stat['name']);

        // Only files are encrypted; a directory entry has no content.
        if (! str_ends_with($stat['name'], '/')) {
            expect($stat['encryption_method'])->toBe(ZipArchive::EM_AES_256, $stat['name']);
        }
    }

    expect($names)->toContain(AddPortableDumpToBackup::FILENAME, 'private/payment-proofs/preuve.pdf')
        ->and($zip->getFromName(AddPortableDumpToBackup::FILENAME))->toBeFalse();

    $zip->setPassword('mot-de-passe-de-test');
    $dump = json_decode((string) $zip->getFromName(AddPortableDumpToBackup::FILENAME), true);
    $zip->close();

    expect($dump['counts']['companies'])->toBe(1);
});

it('refuses to produce an unencrypted archive outside the development machine', function () {
    config(['backup.backup.password' => null]);
    app()->detectEnvironment(fn () => 'production');

    $manifest = Manifest::create($this->root.'/manifest.txt');

    expect(fn () => app(AddPortableDumpToBackup::class)->handle(new BackupManifestWasCreated($manifest)))
        ->toThrow(RuntimeException::class, 'BACKUP_ARCHIVE_PASSWORD');
});

it('adds the portable dump to the backup manifest', function () {
    $manifest = Manifest::create($this->root.'/manifest.txt');

    app(AddPortableDumpToBackup::class)->handle(new BackupManifestWasCreated($manifest));

    expect(iterator_to_array($manifest->files(), false))->toBe([$this->root.DIRECTORY_SEPARATOR.AddPortableDumpToBackup::FILENAME]);
});
