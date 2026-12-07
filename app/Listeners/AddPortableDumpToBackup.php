<?php

namespace App\Listeners;

use App\Support\Backup\PortableDump;
use RuntimeException;
use Spatie\Backup\Events\BackupManifestWasCreated;

/**
 * Each backup contains, at the root of the archive, the portable dump of the
 * database (folio-dump.json) next to the native dump. It is written in the
 * backup's temporary folder, deleted by spatie/laravel-backup at the end.
 *
 * Safeguard: outside a development machine, a backup without a password
 * (hence unencrypted) fails, which triggers the e-mail alert.
 */
class AddPortableDumpToBackup
{
    public const FILENAME = 'folio-dump.json';

    public function __construct(private PortableDump $dump) {}

    public function handle(BackupManifestWasCreated $event): void
    {
        if (blank(config('backup.backup.password')) && ! app()->environment('local', 'testing')) {
            throw new RuntimeException('BACKUP_ARCHIVE_PASSWORD est vide : sauvegarde non chiffrée refusée.');
        }

        $path = dirname($event->manifest->path()).DIRECTORY_SEPARATOR.self::FILENAME;

        $this->dump->write($path);

        $event->manifest->addFiles($path);
    }
}
