<?php

namespace App\Models;

use App\Enums\TimeSheetStatus;
use App\Support\Duration;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\TimeSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Monthly time sheet (time and materials). Status, total and validation are set by
 * BuildTimeSheet and ValidateTimeSheet.
 *
 * @property int $id
 * @property int $mission_id
 * @property int $year
 * @property int $month
 * @property TimeSheetStatus $status
 * @property int $total_minutes
 * @property int|null $hours_per_day
 * @property CarbonImmutable|null $validated_on
 * @property string|null $validated_by
 * @property string|null $signed_file_path
 * @property-read Mission $mission
 * @property-read Collection<int, TimeEntry> $entries
 * @property-read Invoice|null $invoice
 */
#[Fillable(['mission_id', 'year', 'month'])]
class TimeSheet extends Model
{
    /** @use HasFactory<TimeSheetFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'total_minutes' => 0,
    ];

    /**
     * "novembre 2026".
     */
    public function label(): string
    {
        return self::monthLabel($this->year, $this->month);
    }

    public static function monthLabel(int $year, int $month): string
    {
        return CarbonImmutable::create($year, $month, 1)->locale('fr')->translatedFormat('F Y');
    }

    /**
     * Billable days. A validated time sheet keeps the hours per day applied at
     * its validation; before that, it is the current setting.
     */
    public function days(int $hoursPerDay): BigDecimal
    {
        return Duration::days($this->total_minutes, $this->hours_per_day ?? $hoursPerDay);
    }

    public function isValidated(): bool
    {
        return $this->status === TimeSheetStatus::Validated;
    }

    /**
     * @return BelongsTo<Mission, $this>
     */
    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    /**
     * @return HasMany<TimeEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class)->orderBy('worked_on')->orderBy('id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TimeSheetStatus::class,
            'year' => 'integer',
            'month' => 'integer',
            'total_minutes' => 'integer',
            'hours_per_day' => 'integer',
            'validated_on' => 'immutable_date',
        ];
    }
}
