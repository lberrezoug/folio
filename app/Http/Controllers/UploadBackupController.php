<?php

namespace App\Http\Controllers;

use App\Listeners\AddPortableDumpToBackup;
use App\Models\User;
use App\Support\Backup\BackupArchives;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Receives a backup archive from the owner's computer, in chunks small enough
 * for the web server limits. Once complete and recognised, it joins the first
 * backup disk and can be restored like any other.
 */
class UploadBackupController
{
    /** Largest accepted archive, in bytes. */
    private const MAX_BYTES = 8 * 1024 * 1024 * 1024;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isOwner() && $user->hasMfa(), 403);

        $data = $request->validate([
            'upload' => ['required', 'uuid'],
            'offset' => ['required', 'integer', 'min:0', 'max:'.self::MAX_BYTES],
            'last' => ['required', 'boolean'],
            'chunk' => ['required', 'file', 'max:10240'],
        ]);

        $directory = storage_path('app/restore-uploads');
        File::ensureDirectoryExists($directory, 0700);
        $this->forgetAbandoned($directory);

        $part = "{$directory}/{$user->id}-{$data['upload']}.part";
        clearstatcache(true, $part);
        $received = is_file($part) ? (int) filesize($part) : 0;

        if ((int) $data['offset'] !== $received) {
            return response()->json(['received' => $received], 409);
        }

        /** @var UploadedFile $chunk */
        $chunk = $data['chunk'];
        abort_if($received + $chunk->getSize() > self::MAX_BYTES, 422);
        File::append($part, (string) $chunk->get());
        clearstatcache(true, $part);

        if (! $request->boolean('last')) {
            return response()->json(['received' => filesize($part)]);
        }

        try {
            abort_unless($this->isBackup($part), 422, __('backups.upload.invalid'));
            $name = $this->store($part);
        } finally {
            File::delete($part);
        }

        activity('compliance')
            ->causedBy($user)
            ->event('imported')
            ->withProperties(['archive' => $name])
            ->log('Envoi d\'une sauvegarde');

        return response()->json(['name' => $name]);
    }

    private function isBackup(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $found = $zip->locateName(AddPortableDumpToBackup::FILENAME) !== false;
        $zip->close();

        return $found;
    }

    private function store(string $part): string
    {
        $disk = (string) (config('backup.backup.destination.disks')[0] ?? 'backups');
        $name = config('backup.backup.destination.filename_prefix').BackupArchives::UPLOADED_PREFIX.now()->format('Y-m-d-H-i-s').'.zip';
        $stream = fopen($part, 'rb');

        abort_if($stream === false, 500);
        Storage::disk($disk)->writeStream(config('backup.backup.name').'/'.$name, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        return $name;
    }

    private function forgetAbandoned(string $directory): void
    {
        foreach (File::glob($directory.'/*.part') as $file) {
            if (filemtime($file) < now()->subDay()->getTimestamp()) {
                File::delete($file);
            }
        }
    }
}
