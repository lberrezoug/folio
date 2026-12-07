<?php

namespace App\Models;

use App\Enums\AcceptanceDecision;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\LogsModelActivity;
use Carbon\CarbonImmutable;
use Database\Factories\AcceptanceReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acceptance report (PV de reception). Unsigned: deliverables and delivery date can
 * be modified. Signed (scan filed): frozen, only the lifting of reservations changes.
 *
 * @property int $id
 * @property int $mission_id
 * @property CarbonImmutable|null $delivered_on
 * @property string $deliverables
 * @property AcceptanceDecision|null $decision
 * @property string|null $reserves
 * @property CarbonImmutable|null $reserves_due_on
 * @property CarbonImmutable|null $reserves_lifted_on
 * @property string|null $refusal_reason
 * @property CarbonImmutable|null $signed_on
 * @property string|null $signed_file_path
 * @property-read Mission $mission
 */
#[Fillable(['delivered_on', 'deliverables'])]
class AcceptanceReport extends Model
{
    /** @use HasFactory<AcceptanceReportFactory> */
    use HasFactory, LogsModelActivity;

    /**
     * Only attributes that still change after signing.
     */
    private const AFTER_SIGNATURE = ['reserves_lifted_on', 'updated_at'];

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    protected static function booted(): void
    {
        static::updating(function (self $report): void {
            if ($report->getRawOriginal('signed_on') === null) {
                return;
            }

            if (array_diff(array_keys($report->getDirty()), self::AFTER_SIGNATURE) !== []) {
                throw LockedDocumentException::locked('Le PV de réception signé');
            }
        });

        static::deleting(function (self $report): void {
            if ($report->getRawOriginal('signed_on') !== null) {
                throw LockedDocumentException::locked('Le PV de réception signé');
            }
        });
    }

    public function isSigned(): bool
    {
        return $this->signed_on !== null;
    }

    /**
     * Signed, and with no reservation or reservations lifted.
     */
    public function allowsBalanceInvoice(): bool
    {
        return $this->isSigned() && match ($this->decision) {
            AcceptanceDecision::Accepted => true,
            AcceptanceDecision::AcceptedWithReserves => $this->reserves_lifted_on !== null,
            default => false,
        };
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
            'decision' => AcceptanceDecision::class,
            'delivered_on' => 'immutable_date',
            'reserves_due_on' => 'immutable_date',
            'reserves_lifted_on' => 'immutable_date',
            'signed_on' => 'immutable_date',
        ];
    }
}
