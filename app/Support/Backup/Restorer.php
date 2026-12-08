<?php

namespace App\Support\Backup;

use App\Exceptions\RestoreFailed;
use App\Support\Api\ApiAccess;
use App\Support\Data\ResetState;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Restores Folio from one of its backups. Order of operations: check the
 * archive, enter maintenance mode, back up the current state, unpack the files
 * beside the current ones, then replace the database (in one transaction, or by
 * rebuilding it for an older archive) and swap the file folders. Any failure
 * brings the database and files back as they were.
 *
 * @phpstan-import-type Dump from ArchiveReader
 */
class Restorer
{
    /** Prefix of the backup taken just before a restore. */
    public const SAFETY_PREFIX = 'before-restore-';

    /** Maximum duration of a restore, in seconds. */
    public const TIMEOUT = 1800;

    /** Documents carrying a number: those absent from the archive disappear. */
    private const NUMBERED_TABLES = ['sales_documents', 'invoices', 'credit_notes', 'contracts'];

    public function __construct(
        private BackupArchives $archives,
        private ArchiveReader $reader,
        private DatabaseLoader $loader,
        private ManualBackup $backup,
        private RestoreState $state,
        private PortableDump $dumper,
        private Rekeyer $rekeyer,
        private ApiAccess $apiAccess,
    ) {}

    public static function markerPath(): string
    {
        return storage_path('framework/restoring');
    }

    public static function safetyDumpPath(): string
    {
        return storage_path('app/restore-safety/database.json');
    }

    /**
     * Checks the archive and lists what restoring it would lose. Changes nothing.
     * The password and key are only needed for another installation's archive.
     *
     * @return array{name: string, date: string, documents: list<string>, payments: int}
     */
    public function preview(string $id, ?string $password = null, ?string $oldKey = null): array
    {
        return $this->withArchive($id, $password, $oldKey, function (array $archive, string $path, array $dump): array {
            $documents = [];

            foreach (self::NUMBERED_TABLES as $table) {
                $kept = array_flip(array_filter($this->column($dump, $table, 'number')));

                foreach (DB::table($table)->whereNotNull('number')->orderBy('id')->pluck('number') as $number) {
                    if (! isset($kept[(string) $number])) {
                        $documents[] = (string) $number;
                    }
                }
            }

            // An identifier may be used again: the creation time tells payments apart.
            $kept = array_flip(array_map(
                fn (mixed $id, mixed $created): string => $id.'|'.$created,
                $this->column($dump, 'payments', 'id'),
                $this->column($dump, 'payments', 'created_at'),
            ));
            $payments = DB::table('payments')->get(['id', 'created_at'])
                ->reject(fn (object $row): bool => isset($kept[$row->id.'|'.$row->created_at]))
                ->count();

            return [
                'name' => $archive['name'],
                'date' => $archive['date']->format('d/m/Y H:i'),
                'documents' => $documents,
                'payments' => $payments,
            ];
        });
    }

    public function restore(string $id, string $requestedBy, ?string $password = null, ?string $oldKey = null): void
    {
        $this->withArchive($id, $password, $oldKey, function (array $archive, string $path, array $dump) use ($requestedBy, $password): void {
            $wasDown = app()->isDownForMaintenance();
            File::put(self::markerPath(), (string) time());

            try {
                if (! $wasDown) {
                    Artisan::call('down', ['--retry' => 60]);
                }

                // Nothing is written from here on: the safety backup is complete.
                if (! $this->backup->run(self::SAFETY_PREFIX)) {
                    throw new RestoreFailed(__('backups.restore.safety_failed'));
                }

                $this->replace($path, $dump, $archive['name'], $requestedBy, $password);
            } finally {
                if (! $wasDown) {
                    Artisan::call('up');
                }

                File::delete(self::markerPath());
            }
        });
    }

    /**
     * Lifts the maintenance mode left by a restore whose process was killed: no
     * access to the server is needed to get Folio back.
     */
    public function recover(): void
    {
        $marker = self::markerPath();

        if (! is_file($marker) || filemtime($marker) > now()->subSeconds(self::TIMEOUT + 60)->getTimestamp()) {
            return;
        }

        $files = $this->filesDirectory();
        $previous = File::glob($files.'.before-restore-*');

        if (! is_dir($files) && $previous !== []) {
            rename((string) end($previous), $files);
        }

        if (is_file(self::safetyDumpPath())) {
            $this->restoreSafetyDump();
        }

        Artisan::call('up');
        File::delete($marker);
        // A data reset leaves the same marker.
        $reset = app(ResetState::class);

        if ($reset->isPending()) {
            $reset->set(ResetState::FAILED, __('data.reset.interrupted'));
        } else {
            $this->state->set(RestoreState::FAILED, __('backups.restore.interrupted'));
        }
    }

    /**
     * @template T
     *
     * @param  callable(array{id: string, disk: string, path: string, name: string, date: CarbonImmutable, size: int, manual: bool, uploaded: bool}, string, Dump): T  $callback
     * @return T
     */
    private function withArchive(string $id, ?string $password, ?string $oldKey, callable $callback): mixed
    {
        $archive = $this->archives->find($id) ?? throw new RestoreFailed(__('backups.download.gone'));
        $work = storage_path('app/restore-temp/'.Str::uuid()->toString());
        File::ensureDirectoryExists($work, 0700);

        try {
            $path = $this->reader->copy($archive['disk'], $archive['path'], $work);
            $dump = $this->reader->read($path, filled($password) ? $password : null);

            if (filled($oldKey)) {
                $dump = $this->rekeyer->rekey($dump, trim((string) $oldKey));
            }

            $this->reader->checkCompatibility($dump);

            return $callback($archive, $path, $dump);
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * @param  Dump  $dump
     */
    private function replace(string $path, array $dump, string $name, string $requestedBy, ?string $password): void
    {
        $files = $this->filesDirectory();
        $stamp = now()->format('Ymd-His');
        $staging = $files.'.restoring-'.$stamp;
        $previous = $files.'.before-restore-'.$stamp;
        $swapped = false;

        try {
            $this->unpack($path, $password, array_map('strval', array_keys($dump['files'])), $files, $staging);

            $commit = function () use ($name, $requestedBy, $files, $staging, $previous, &$swapped): void {
                $this->forgetSessionsAndJobs();
                $this->apiAccess->closeInDatabase();

                activity('compliance')
                    ->event('restored')
                    ->withProperties(['archive' => $name, 'requested_by' => $requestedBy])
                    ->log('Restauration d\'une sauvegarde');

                // Last step: a failure here brings the database back.
                $this->swap($files, $staging, $previous);
                $swapped = true;
            };

            if ($this->hasCurrentStructure($dump)) {
                $this->loadInTransaction($dump, $commit);
            } else {
                $this->rebuildFrom($dump, $commit);
            }
        } catch (Throwable $exception) {
            if ($swapped) {
                File::deleteDirectory($files);
                rename($previous, $files);
            }

            throw $exception;
        } finally {
            File::deleteDirectory($staging);
        }

        // Only now: a failed restore must leave the tokens as they were.
        $this->apiAccess->forgetSeals();

        // Only the folder replaced by this restore is kept.
        foreach (File::glob($files.'.before-restore-*') as $old) {
            if ($old !== $previous) {
                File::deleteDirectory($old);
            }
        }

        Artisan::call('settings:clear-cache');
    }

    /**
     * @param  Dump  $dump
     */
    private function hasCurrentStructure(array $dump): bool
    {
        return array_diff(DB::table('migrations')->pluck('migration')->all(), $dump['migrations']) === [];
    }

    /**
     * Loads and checks the dump in one transaction, then runs $then inside it.
     *
     * @param  Dump  $dump
     */
    private function loadInTransaction(array $dump, ?Closure $then = null): void
    {
        Schema::withoutForeignKeyConstraints(function () use ($dump, $then): void {
            DB::transaction(function () use ($dump, $then): void {
                // SQLite ignores the switch above inside a transaction.
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }

                $this->loader->load($dump);
                $this->loader->verifyCounts($dump);
                $this->loader->verifyTotals($dump);
                $this->loader->verifyEncrypted($dump);

                if ($then !== null) {
                    $then();
                }
            });
        });
    }

    /**
     * Archive from an earlier structure: the tables are recreated, which no
     * transaction can undo. A dump of the current database is kept until the end.
     *
     * @param  Dump  $dump
     */
    private function rebuildFrom(array $dump, Closure $commit): void
    {
        $this->writeSafetyDump();

        try {
            $this->loader->rebuild($dump);
            $this->loadInTransaction($dump);

            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RestoreFailed(__('console.test_backup_restore.migrations_failed', ['output' => trim(Artisan::output())]));
            }

            $commit();
        } catch (Throwable $exception) {
            $this->restoreSafetyDump();

            throw $exception;
        }

        File::delete(self::safetyDumpPath());
    }

    public function writeSafetyDump(): void
    {
        File::ensureDirectoryExists(dirname(self::safetyDumpPath()), 0700);
        // The way back after a failure: the API tokens too, unlike a backup.
        $this->dumper->write(self::safetyDumpPath(), withTokens: true);
        chmod(self::safetyDumpPath(), 0600);
    }

    /**
     * Rebuilds the database from the dump taken before a rebuild.
     */
    private function restoreSafetyDump(): void
    {
        /** @var Dump $dump */
        $dump = json_decode((string) File::get(self::safetyDumpPath()), true, flags: JSON_THROW_ON_ERROR);

        $this->loader->rebuild($dump);
        $this->loadInTransaction($dump);
        File::delete(self::safetyDumpPath());
    }

    /**
     * Writes the private files of the archive into $staging.
     *
     * @param  list<string>  $names  already checked by the reader
     */
    private function unpack(string $path, ?string $password, array $names, string $files, string $staging): void
    {
        $relative = rtrim(str_replace('\\', '/', (string) config('backup.backup.source.files.relative_path')), '/').'/';
        $folder = Str::after(str_replace('\\', '/', $files), $relative).'/';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RestoreFailed(__('console.test_backup_restore.archive_unreadable'));
        }

        try {
            $zip->setPassword(filled($password) ? $password : (string) config('backup.backup.password'));
            File::ensureDirectoryExists($staging, 0700);

            foreach ($names as $name) {
                if (! str_starts_with($name, $folder)) {
                    throw new RestoreFailed(__('console.test_backup_restore.file_unreadable', ['name' => $name]));
                }

                $target = $staging.'/'.substr($name, strlen($folder));
                File::ensureDirectoryExists(dirname($target), 0700);
                $source = $zip->getStream($name);

                if ($source === false || file_put_contents($target, $source) === false) {
                    throw new RestoreFailed(__('console.test_backup_restore.file_unreadable', ['name' => $name]));
                }

                fclose($source);
            }
        } finally {
            $zip->close();
        }
    }

    private function swap(string $files, string $staging, string $previous): void
    {
        if (is_dir($files) && ! rename($files, $previous)) {
            throw new RestoreFailed(__('backups.restore.files_failed'));
        }

        if (! rename($staging, $files)) {
            if (is_dir($previous)) {
                rename($previous, $files);
            }

            throw new RestoreFailed(__('backups.restore.files_failed'));
        }
    }

    /**
     * Everyone signs in again, and nothing queued before the restore is sent.
     */
    private function forgetSessionsAndJobs(): void
    {
        DB::table('sessions')->delete();
        DB::table('password_reset_tokens')->delete();
        DB::table('jobs')->where('queue', '!=', 'backups')->delete();
    }

    private function filesDirectory(): string
    {
        return rtrim((string) (config('backup.backup.source.files.include')[0] ?? storage_path('app/private')), '/\\');
    }

    /**
     * Values of one column of a dumped table.
     *
     * @param  Dump  $dump
     * @return list<mixed>
     */
    private function column(array $dump, string $table, string $column): array
    {
        $data = $dump['tables'][$table] ?? null;
        $position = $data === null ? false : array_search($column, $data['columns'], true);

        return $position === false ? [] : array_map(fn (array $row): mixed => $row[$position] ?? null, $data['rows']);
    }
}
