<?php

namespace App\Models;

use App\Enums\InterventionResult;
use Carbon\CarbonImmutable;
use Database\Factories\InterventionReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $mission_id
 * @property CarbonImmutable $intervened_on
 * @property string|null $site
 * @property string|null $arrived_at
 * @property string|null $left_at
 * @property string $request
 * @property string $work_done
 * @property string|null $materials
 * @property InterventionResult $result
 * @property string|null $recommendations
 * @property list<string>|null $attachments paths on the private disk (folder intervention-reports)
 * @property int|null $billed_minutes
 * @property-read Mission $mission
 */
#[Fillable(['intervened_on', 'site', 'arrived_at', 'left_at', 'request', 'work_done', 'materials', 'result', 'recommendations', 'attachments', 'billed_minutes'])]
class InterventionReport extends Model
{
    public const MAX_ATTACHMENTS = 10;

    private const ATTACHMENT_PATH = '#\\Aintervention-reports/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\\.(pdf|png|jpg)\\z#';

    /** @use HasFactory<InterventionReportFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // Files removed from the report, or left by a deleted report, do not stay on the disk.
        static::updated(function (self $report): void {
            $removed = array_values(array_diff((array) json_decode((string) $report->getRawOriginal('attachments'), true), $report->attachments ?? []));

            // Only once the enclosing transaction is committed: a rollback keeps the row, and so its files.
            DB::afterCommit(fn () => Storage::disk('local')->delete($removed));
        });

        static::deleted(function (self $report): void {
            $paths = $report->attachments ?? [];

            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        });

        static::saving(function (self $report): void {
            self::validateAttachments($report);

            // HH:MM format: string order follows time order.
            if ($report->arrived_at !== null && $report->left_at !== null && $report->left_at <= $report->arrived_at) {
                throw ValidationException::withMessages(['left_at' => 'L\'heure de départ suit l\'heure d\'arrivée.']);
            }
        });
    }

    /**
     * Files of the report only: a stored UUID name in its folder, ten at most. The paths come from the
     * upload field, which only lets through files stored by the request or already on the record.
     */
    private static function validateAttachments(self $report): void
    {
        // Whatever was assigned: the documented type is the valid one, this is what checks it.
        /** @var mixed $attachments */
        $attachments = $report->attachments;

        if ($attachments === null) {
            return;
        }

        $valid = is_array($attachments)
            && count($attachments) <= self::MAX_ATTACHMENTS
            && array_is_list($attachments)
            && collect($attachments)->every(fn (mixed $path): bool => self::isValidAttachmentPath($path))
            // A file belongs to one report: removing it from this one must never destroy another's.
            && collect($attachments)->every(fn (string $path): bool => ! self::query()
                ->when($report->exists, fn ($query) => $query->whereKeyNot($report->getKey()))
                ->whereJsonContains('attachments', $path)
                ->exists());

        if (! $valid) {
            throw ValidationException::withMessages(['attachments' => __('missions.intervention.attachments_invalid')]);
        }
    }

    /**
     * A stored UUID name in the reports folder. Also checked where a file is served: a path that reached the
     * database another way (restored backup) must not be able to point elsewhere.
     */
    public static function isValidAttachmentPath(mixed $path): bool
    {
        return is_string($path) && preg_match(self::ATTACHMENT_PATH, $path) === 1;
    }

    /**
     * @return BelongsTo<Mission, $this>
     */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'intervened_on' => 'immutable_date',
            'result' => InterventionResult::class,
            'billed_minutes' => 'integer',
            'attachments' => 'array',
        ];
    }
}
