<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Backup\BackupArchives;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Download of a backup archive. The link is signed, short lived and only valid
 * for the owner who requested it (signed "user" parameter). The archive stays
 * encrypted and stays on its disk.
 */
class DownloadBackupController
{
    public function __invoke(Request $request, BackupArchives $archives, string $archive): StreamedResponse
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->isOwner()
                && $user->hasMfa()
                && (string) $request->query('user') === (string) $user->id,
            403,
        );

        $found = $archives->find($archive);

        abort_if($found === null, 404);

        return response()->streamDownload(function () use ($found): void {
            $stream = Storage::disk($found['disk'])->readStream($found['path']);

            if (is_resource($stream)) {
                // Chunks sent as they come: the archive never sits in memory.
                while (! feof($stream)) {
                    echo fread($stream, 1024 * 1024);
                    flush();
                }

                fclose($stream);
            }
        }, $found['name'], [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
            // A large archive goes straight through nginx, without a temporary copy.
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
