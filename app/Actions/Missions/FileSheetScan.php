<?php

namespace App\Actions\Missions;

use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\MissionSheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Filing of the signed scan (already on the private disk) of an issued sheet. Only kinds the client
 * signs accept one, and only once: the scan then stays with the sheet.
 */
final class FileSheetScan
{
    private const PATH = '#\Amission-sheets/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(pdf|png|jpg)\z#';

    /**
     * The path comes from the browser: it is only trusted if it has the shape of a file just stored by
     * PrivateDocumentUpload in the sheets folder, exists, and belongs to no sheet yet. The same test
     * decides whether a refused upload may be deleted, so a tampered request cannot delete or attach
     * somebody else's file.
     */
    public static function isUnclaimedUpload(string $path): bool
    {
        return preg_match(self::PATH, $path) === 1
            && Storage::disk('local')->exists($path)
            && ! MissionSheet::query()->where('signed_file_path', $path)->exists();
    }

    public function handle(MissionSheet $sheet, string $path): MissionSheet
    {
        if (! self::isUnclaimedUpload($path)) {
            throw MissionException::scanNotAllowed();
        }

        return DB::transaction(function () use ($sheet, $path): MissionSheet {
            $current = MissionSheet::query()->lockForUpdate()->findOrFail($sheet->id);

            if (! $current->kind->acceptsSignedScan() || ! $current->isIssued()) {
                throw MissionException::scanNotAllowed();
            }

            if ($current->signed_file_path !== null) {
                throw LockedDocumentException::locked(__('actions.subjects.signed_scan'));
            }

            $current->forceFill(['signed_file_path' => $path])->save();

            $sheet->setRawAttributes($current->getAttributes(), sync: true);

            return $sheet;
        });
    }
}
