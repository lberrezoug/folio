<?php

namespace App\Support\Backup;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Backup archives found on the destination disks of spatie/laravel-backup.
 * An archive is designated by an opaque identifier, never by a path coming
 * from the browser: only a listed file can be downloaded.
 */
class BackupArchives
{
    /** Name prefix of an archive sent from the settings page. */
    public const UPLOADED_PREFIX = 'uploaded-';

    /** Lifetime of a download link. */
    public const LINK_MINUTES = 10;

    /** @var list<string> disks that could not be read by the last listing */
    private array $unreachable = [];

    /**
     * Archives of every destination disk, newest first.
     *
     * @return list<array{id: string, disk: string, path: string, name: string, date: CarbonImmutable, size: int, manual: bool, uploaded: bool}>
     */
    public function all(): array
    {
        $archives = [];
        $this->unreachable = [];

        foreach ((array) config('backup.backup.destination.disks') as $disk) {
            try {
                $storage = Storage::disk($disk);

                foreach ($storage->files((string) config('backup.backup.name')) as $path) {
                    if (! str_ends_with($path, '.zip')) {
                        continue;
                    }

                    $archives[] = [
                        'id' => $this->id($disk, $path),
                        'disk' => $disk,
                        'path' => $path,
                        'name' => basename($path),
                        'date' => CarbonImmutable::createFromTimestamp($storage->lastModified($path), (string) config('app.timezone')),
                        'size' => $storage->size($path),
                        'manual' => str_starts_with(basename($path), config('backup.backup.destination.filename_prefix').ManualBackup::PREFIX),
                        'uploaded' => str_starts_with(basename($path), config('backup.backup.destination.filename_prefix').self::UPLOADED_PREFIX),
                    ];
                }
            } catch (Throwable $exception) {
                // An off-site server that is down must not hide the other disks.
                report($exception);
                $this->unreachable[] = $disk;
            }
        }

        usort($archives, fn (array $a, array $b): int => $b['date'] <=> $a['date']);

        return $archives;
    }

    /**
     * @return list<string>
     */
    public function unreachableDisks(): array
    {
        return $this->unreachable;
    }

    /**
     * @return array{id: string, disk: string, path: string, name: string, date: CarbonImmutable, size: int, manual: bool, uploaded: bool}|null
     */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $archive) {
            if (hash_equals($archive['id'], $id)) {
                return $archive;
            }
        }

        return null;
    }

    public function id(string $disk, string $path): string
    {
        return hash('sha256', $disk.':'.$path);
    }

    /**
     * Signed download link, short lived, tied to the account that requested it.
     */
    public function downloadUrl(string $id, User $user): string
    {
        return URL::temporarySignedRoute('backups.download', now()->addMinutes(self::LINK_MINUTES), [
            'archive' => $id,
            'user' => $user->id,
        ]);
    }
}
