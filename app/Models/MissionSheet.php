<?php

namespace App\Models;

use App\Enums\MissionSheetKind;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\LogsModelActivity;
use App\Support\Missions\SheetData;
use Carbon\CarbonImmutable;
use Database\Factories\MissionSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Kick-off, delivery or closing sheet of a mission. Draft: data can change. Issued: frozen, only
 * the signed scan can still be filed.
 *
 * @property int $id
 * @property int $mission_id
 * @property MissionSheetKind $kind
 * @property array<string, mixed> $data encrypted
 * @property CarbonImmutable|null $issued_on
 * @property string|null $signed_file_path
 * @property-read Mission $mission
 */
#[Fillable(['kind', 'data'])]
class MissionSheet extends Model
{
    /** @use HasFactory<MissionSheetFactory> */
    use HasFactory, LogsModelActivity;

    /**
     * Only attributes that still change after issue.
     */
    private const AFTER_ISSUE = ['signed_file_path', 'updated_at'];

    /** @var list<string> */
    protected array $sensitiveAttributes = ['data'];

    protected static function booted(): void
    {
        static::saving(function (self $sheet): void {
            SheetData::validate($sheet->kind, $sheet->data);

            if ($sheet->kind->isUnique() && ($sheet->isDirty('kind') || ! $sheet->exists)) {
                $taken = self::query()
                    ->where('mission_id', $sheet->mission_id)
                    ->where('kind', $sheet->kind->value)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages(['kind' => __('errors.mission.sheet_exists', ['kind' => $sheet->kind->getLabel()])]);
                }
            }
        });

        static::updating(function (self $sheet): void {
            if ($sheet->getRawOriginal('issued_on') === null) {
                return;
            }

            if (array_diff(array_keys($sheet->getDirty()), self::AFTER_ISSUE) !== []) {
                throw LockedDocumentException::locked(__('actions.subjects.issued_sheet'), feminine: true);
            }
        });

        static::deleting(function (self $sheet): void {
            if ($sheet->getRawOriginal('issued_on') !== null) {
                throw LockedDocumentException::locked(__('actions.subjects.issued_sheet'), feminine: true);
            }
        });
    }

    public function isIssued(): bool
    {
        return $this->issued_on !== null;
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
            'kind' => MissionSheetKind::class,
            'data' => 'encrypted:array',
            'issued_on' => 'immutable_date',
        ];
    }
}
