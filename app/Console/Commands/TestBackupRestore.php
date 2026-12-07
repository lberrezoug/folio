<?php

namespace App\Console\Commands;

use App\Exceptions\RestoreFailed;
use App\Support\Backup\ArchiveReader;
use App\Support\Backup\DatabaseLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Restore test of a backup onto a blank database, to run regularly
 * on a separate machine, never in production.
 *
 * Checks: archive encrypted with AES-256 and readable with BACKUP_ARCHIVE_PASSWORD,
 * native dump present, private files intact (SHA-256), backup compatible
 * with the code, identical APP_KEY, then restore of the portable dump into the
 * "restore_test" connection (migrations, then data) and comparison of the row count,
 * of the amount totals and of the readability of each encrypted field.
 * Full procedure: docs/backup-restore.md.
 *
 * @phpstan-import-type Dump from ArchiveReader
 */
class TestBackupRestore extends Command
{
    protected $signature = 'folio:backup:test-restore
        {archive? : Path of a local archive; default: the most recent one of the backup disks}
        {--connection=restore_test : Connection of the blank database (config/database.php)}
        {--fresh : Empty the target database first if it already has tables}
        {--allow-missing-native-dump : Accept an archive without a native dump (backup --only-files)}';

    protected $description = 'Restore a backup onto a blank database and check that it is complete';

    private ArchiveReader $reader;

    private DatabaseLoader $loader;

    public function handle(ArchiveReader $reader, DatabaseLoader $loader): int
    {
        $this->reader = $reader;
        $this->loader = $loader;

        if ($this->laravel->isProduction()) {
            $this->error(__('console.test_backup_restore.local_only'));

            return self::FAILURE;
        }

        $work = rtrim((string) config('backup.backup.temporary_directory', storage_path('app/backup-temp')), '/\\')
            .DIRECTORY_SEPARATOR.'restore-'.Str::uuid()->toString();
        File::ensureDirectoryExists($work);

        try {
            $archive = $this->archive($work);
            $dump = $this->reader->read($archive);
            $this->components->twoColumnDetail(__('console.test_backup_restore.aes_label'), __('console.test_backup_restore.aes_files', ['count' => $this->reader->entryCount]));
            $this->checkNativeDump($this->reader);
            $this->components->twoColumnDetail(__('console.test_backup_restore.files_label'), __('console.test_backup_restore.files_intact', ['count' => count($dump['files'])]));
            $this->reader->checkCompatibility($dump);
            $this->components->twoColumnDetail(__('console.test_backup_restore.compat_label'), 'OK');

            $connection = (string) $this->option('connection');
            $this->prepareTarget($connection);
            $rows = $this->restore($dump, $connection);
            $decrypted = $this->verify($dump, $connection);

            $this->newLine();
            $this->info(__('console.test_backup_restore.success', [
                'tables' => count($dump['tables']),
                'rows' => $rows,
                'files' => count($dump['files']),
                'decrypted' => $decrypted,
            ]));

            return self::SUCCESS;
        } catch (RestoreFailed $exception) {
            $this->newLine();
            $this->error(__('console.test_backup_restore.failed', ['message' => $exception->getMessage()]));

            return self::FAILURE;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Archive given as argument, or local copy of the most recent one on the backup disks.
     */
    private function archive(string $work): string
    {
        $argument = $this->argument('archive');

        if (is_string($argument) && $argument !== '') {
            if (! is_file($argument)) {
                throw new RestoreFailed(__('console.test_backup_restore.archive_not_found', ['archive' => $argument]));
            }

            $this->components->twoColumnDetail('Archive', basename($argument));

            return $argument;
        }

        $latest = null;

        foreach ((array) config('backup.backup.destination.disks', []) as $disk) {
            $storage = Storage::disk((string) $disk);

            foreach ($storage->files((string) config('backup.backup.name')) as $file) {
                if (str_ends_with($file, '.zip') && ($latest === null || $storage->lastModified($file) > $latest['time'])) {
                    $latest = ['disk' => (string) $disk, 'file' => $file, 'time' => $storage->lastModified($file)];
                }
            }
        }

        if ($latest === null) {
            throw new RestoreFailed(__('console.test_backup_restore.no_backup', ['disks' => implode(', ', (array) config('backup.backup.destination.disks', []))]));
        }

        $this->components->twoColumnDetail('Archive', "{$latest['disk']} : {$latest['file']}");

        return $this->reader->copy($latest['disk'], $latest['file'], $work);
    }

    private function checkNativeDump(ArchiveReader $reader): void
    {
        if ($reader->nativeDumps !== []) {
            $this->components->twoColumnDetail(__('console.test_backup_restore.native_label'), implode(', ', $reader->nativeDumps));

            return;
        }

        if (! $this->option('allow-missing-native-dump')) {
            throw new RestoreFailed(__('console.test_backup_restore.native_missing'));
        }

        $this->components->twoColumnDetail(__('console.test_backup_restore.native_label'), '<fg=yellow>'.__('console.test_backup_restore.native_tolerated').'</>');
    }

    private function prepareTarget(string $connection): void
    {
        $target = config("database.connections.{$connection}");
        $defaultName = (string) config('database.default');
        $default = (array) config("database.connections.{$defaultName}");

        if (! is_array($target)) {
            throw new RestoreFailed(__('console.test_backup_restore.unknown_connection', ['connection' => $connection]));
        }

        $same = $connection === $defaultName || (
            ($target['driver'] ?? null) === ($default['driver'] ?? null)
            && ($target['database'] ?? null) === ($default['database'] ?? null)
            && ($target['host'] ?? null) === ($default['host'] ?? null)
            && ($target['port'] ?? null) === ($default['port'] ?? null)
        );

        if ($same) {
            throw new RestoreFailed(__('console.test_backup_restore.target_is_working_db'));
        }

        if (($target['driver'] ?? null) === 'sqlite' && ($target['database'] ?? ':memory:') !== ':memory:' && ! is_file((string) $target['database'])) {
            File::ensureDirectoryExists(dirname((string) $target['database']));
            touch((string) $target['database']);
        }

        DB::purge($connection);
        $tables = Schema::connection($connection)->getTableListing(schemaQualified: false);

        if ($tables !== []) {
            if (! $this->option('fresh')) {
                throw new RestoreFailed(__('console.test_backup_restore.target_not_empty', ['count' => count($tables)]));
            }

            Schema::connection($connection)->dropAllTables();
        }

        $this->components->twoColumnDetail(__('console.test_backup_restore.target_label'), __('console.test_backup_restore.target_blank', ['connection' => $connection, 'driver' => $target['driver']]));
    }

    /**
     * Migrations then data, in foreign key order. Returns the number of rows inserted.
     *
     * @param  Dump  $dump
     */
    private function restore(array $dump, string $connection): int
    {
        $previous = (string) config('database.default');

        // Migrations (including those of the settings) write to the default connection.
        config(['database.default' => $connection]);
        DB::setDefaultConnection($connection);

        try {
            if (Artisan::call('migrate', ['--database' => $connection, '--force' => true]) !== 0) {
                throw new RestoreFailed(__('console.test_backup_restore.migrations_failed', ['output' => trim(Artisan::output())]));
            }

            $inserted = 0;

            Schema::connection($connection)->withoutForeignKeyConstraints(function () use ($dump, $connection, &$inserted): void {
                $inserted = $this->loader->load($dump, $connection);
            });

            foreach ($this->loader->ignoredColumns as $ignored) {
                [$table, $columns] = explode(': ', $ignored, 2);
                $this->components->warn(__('console.test_backup_restore.columns_ignored', ['table' => $table, 'columns' => $columns]));
            }

            $this->components->twoColumnDetail(__('console.test_backup_restore.restored_label'), __('console.test_backup_restore.restored_rows', ['count' => $inserted]));

            return $inserted;
        } finally {
            config(['database.default' => $previous]);
            DB::setDefaultConnection($previous);
        }
    }

    /**
     * Row count, amount totals and readability of each encrypted field.
     * Returns the number of encrypted values re-read.
     *
     * @param  Dump  $dump
     */
    private function verify(array $dump, string $connection): int
    {
        $this->loader->verifyCounts($dump, $connection);
        $this->components->twoColumnDetail(__('console.test_backup_restore.rows_label'), __('console.test_backup_restore.rows_identical', ['count' => count($dump['counts'])]));

        $totals = $this->loader->verifyTotals($dump, $connection);
        $this->components->twoColumnDetail(__('console.test_backup_restore.totals_label'), implode(', ', array_map(
            fn (string $key, string $value): string => "{$key} = {$value}",
            array_keys($totals),
            $totals,
        )));

        $decrypted = $this->loader->verifyEncrypted($dump, $connection);
        $this->components->twoColumnDetail(__('console.test_backup_restore.encrypted_label'), (string) $decrypted);

        return $decrypted;
    }
}
