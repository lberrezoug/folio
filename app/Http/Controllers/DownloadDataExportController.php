<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Compliance\FullDataExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One-time download of a full export. The link is signed, expires after
 * one hour and is only valid for the owner who requested it (signed
 * "user" parameter); the archive is deleted as soon as it has been sent.
 */
class DownloadDataExportController
{
    public function __invoke(Request $request, FullDataExport $exports, string $export): StreamedResponse
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->isOwner()
                && $user->hasMfa()
                && (string) $request->query('user') === (string) $user->id,
            403,
        );
        abort_unless(Str::isUuid($export), 404);

        $disk = Storage::disk('local');
        $path = FullDataExport::DIRECTORY."/{$export}.zip";

        abort_unless($disk->exists($path), 404);

        return response()->streamDownload(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }

            $disk->delete($path);
        }, $exports->filename(), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
