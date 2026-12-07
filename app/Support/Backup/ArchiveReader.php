<?php

namespace App\Support\Backup;

use App\Exceptions\RestoreFailed;
use App\Listeners\AddPortableDumpToBackup;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use JsonException;
use ZipArchive;

/**
 * Opens a backup archive and checks it before anything is restored: AES-256
 * encryption, password, fingerprint of each file, format of the portable dump
 * and compatibility with this installation. Nothing is written.
 *
 * @phpstan-type Dump array{format: string, version: int, key_check: string, migrations: list<string>, tables: array<string, array{columns: list<string>, rows: list<list<mixed>>}>, counts: array<string, int>, totals: array<string, string>, files: array<string, string>}
 */
class ArchiveReader
{
    /** Number of encrypted entries of the last archive read. */
    public int $entryCount = 0;

    /** @var list<string> native database dumps found in the last archive read */
    public array $nativeDumps = [];

    /**
     * Local copy of an archive stored on a backup disk.
     */
    public function copy(string $disk, string $file, string $directory): string
    {
        $local = $directory.DIRECTORY_SEPARATOR.basename($file);
        $source = Storage::disk($disk)->readStream($file);
        $target = fopen($local, 'wb');

        if (! is_resource($source) || $target === false) {
            throw new RestoreFailed(__('console.test_backup_restore.copy_failed', ['file' => $file]));
        }

        stream_copy_to_stream($source, $target);
        fclose($source);
        fclose($target);

        return $local;
    }

    /**
     * Checks the encryption, the password, the native dump and the fingerprint of the
     * files, then returns the decoded portable dump.
     *
     * @return Dump
     */
    public function read(string $archive, ?string $password = null): array
    {
        $zip = new ZipArchive;

        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RestoreFailed(__('console.test_backup_restore.archive_unreadable'));
        }

        try {
            $entries = [];

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if ($stat === false) {
                    continue;
                }

                // On Windows, ZipArchive keeps the "\" of the source path.
                $name = str_replace('\\', '/', $stat['name']);

                if (str_ends_with($name, '/')) {
                    continue;
                }

                if ($stat['encryption_method'] !== ZipArchive::EM_AES_256) {
                    throw new RestoreFailed(__('console.test_backup_restore.not_encrypted', ['name' => $name]));
                }

                $entries[$name] = ['index' => $index, 'size' => $stat['size']];
            }
            $this->entryCount = count($entries);

            $password ??= config('backup.backup.password');

            if (! is_string($password) || $password === '') {
                throw new RestoreFailed(__('console.test_backup_restore.password_empty'));
            }

            $zip->setPassword($password);

            if (! isset($entries[AddPortableDumpToBackup::FILENAME])) {
                throw new RestoreFailed(__('console.test_backup_restore.portable_missing', ['file' => AddPortableDumpToBackup::FILENAME]));
            }

            $json = $zip->getFromIndex($entries[AddPortableDumpToBackup::FILENAME]['index']);

            if ($json === false) {
                throw new RestoreFailed(__('console.test_backup_restore.password_wrong'));
            }

            $this->nativeDumps = array_keys(array_filter(
                $entries,
                fn (array $entry, string $name): bool => str_starts_with($name, 'db-dumps/') && $entry['size'] > 0,
                ARRAY_FILTER_USE_BOTH,
            ));

            try {
                $dump = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RestoreFailed(__('console.test_backup_restore.portable_unreadable'));
            }

            if (! is_array($dump) || ($dump['format'] ?? null) !== PortableDump::FORMAT || ($dump['version'] ?? null) !== PortableDump::VERSION) {
                throw new RestoreFailed(__('console.test_backup_restore.portable_format'));
            }

            foreach (['key_check', 'migrations', 'tables', 'counts', 'totals', 'files'] as $key) {
                if (! array_key_exists($key, $dump)) {
                    throw new RestoreFailed(__('console.test_backup_restore.portable_incomplete', ['key' => $key]));
                }
            }

            $this->checkFiles($zip, $entries, (array) $dump['files']);

            /** @var Dump $dump */
            return $dump;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<string, array{index: int, size: int}>  $entries
     * @param  array<array-key, mixed>  $files
     */
    private function checkFiles(ZipArchive $zip, array $entries, array $files): void
    {
        foreach ($files as $name => $expected) {
            $name = (string) $name;

            // The name becomes a path at restore: it must stay inside the archive folders.
            if (str_starts_with($name, '/') || str_contains($name, '\\') || in_array('..', explode('/', $name), true)) {
                throw new RestoreFailed(__('console.test_backup_restore.file_unreadable', ['name' => $name]));
            }

            if (! isset($entries[$name])) {
                throw new RestoreFailed(__('console.test_backup_restore.file_missing', ['name' => $name]));
            }

            $stream = $zip->getStreamIndex($entries[$name]['index']);

            if ($stream === false) {
                throw new RestoreFailed(__('console.test_backup_restore.file_unreadable', ['name' => $name]));
            }

            $context = hash_init('sha256');
            hash_update_stream($context, $stream);
            fclose($stream);

            if (! hash_equals((string) $expected, hash_final($context))) {
                throw new RestoreFailed(__('console.test_backup_restore.hash_differs', ['name' => $name]));
            }
        }
    }

    /**
     * The backup must come from an equal or older code version, and
     * APP_KEY must be the one that encrypted the data.
     *
     * @param  Dump  $dump
     */
    public function checkCompatibility(array $dump): void
    {
        $migrator = app('migrator');
        $known = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));
        $unknown = array_values(array_diff($dump['migrations'], $known));

        if ($unknown !== []) {
            throw new RestoreFailed(__('console.test_backup_restore.newer_backup', ['migrations' => implode(', ', $unknown)]));
        }

        try {
            $valid = Crypt::decryptString($dump['key_check']) === PortableDump::KEY_CHECK;
        } catch (DecryptException) {
            $valid = false;
        }

        if (! $valid) {
            throw new RestoreFailed(__('console.test_backup_restore.app_key_mismatch'));
        }
    }
}
