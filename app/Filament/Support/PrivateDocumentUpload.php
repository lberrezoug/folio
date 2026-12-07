<?php

namespace App\Filament\Support;

use App\Filament\Forms\Components\GuardedFileUpload;
use App\Support\FreshUploads;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Scanned document (signed quote, payment notice): PDF, PNG or JPG of at most 10 MB,
 * renamed to a UUID on the private "local" disk. The extension comes from the
 * file's real type, never from the supplied name.
 *
 * Every upload field of the application is a GuardedFileUpload: Filament passes a string sent by the
 * browser through unchanged (it is a path to "an existing file"), so without it a tampered request
 * could attach or serve any file of the private disk, or make a failure handler delete it.
 */
final class PrivateDocumentUpload
{
    public const TYPES = ['application/pdf', 'image/png', 'image/jpeg'];

    public const MAX_KILOBYTES = 10240;

    /**
     * @param  Closure(BaseFileUpload): (string|array<array-key, string>|null)|null  $existing  value(s) already saved
     *                                                                                          for a field that edits a record: they stay valid as they are
     */
    public static function make(string $name, string $directory, ?Closure $existing = null): GuardedFileUpload
    {
        return GuardedFileUpload::make($name)
            ->savedPaths($existing)
            ->acceptedFileTypes(self::TYPES)
            ->maxSize(self::MAX_KILOBYTES)
            ->disk('local')
            ->directory($directory)
            ->visibility('private')
            ->getUploadedFileNameForStorageUsing(
                fn (TemporaryUploadedFile $file): string => Str::uuid().'.'.self::extensionFor($file),
            );
    }

    /**
     * Deletes a file that ended up attached to nothing, only if this request has just stored it: the path
     * comes from the browser and must never be able to delete somebody else's file.
     */
    public static function discard(mixed $path): void
    {
        if (is_string($path) && app(FreshUploads::class)->has($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    private static function extensionFor(TemporaryUploadedFile $file): string
    {
        return match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => 'pdf',
        };
    }
}
