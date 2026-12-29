<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\PreparedMissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mission described through the API and waiting for its quote to be accepted. Not a mission yet:
 * it does not make the company a client and goes away with a deleted draft.
 *
 * @property int $id
 * @property int $sales_document_id
 * @property string $public_id identifier of the future mission
 * @property string $title
 * @property list<array{id: string, title: string, token?: string}> $tasks with the token of those added later
 * @property string $api_token_name
 * @property-read SalesDocument $quote
 */
#[Fillable(['title', 'tasks'])]
class PreparedMission extends Model
{
    /** @use HasFactory<PreparedMissionFactory> */
    use HasFactory, HasPublicId;

    protected static function booted(): void
    {
        // The API clients look for changed quotes by date. No model event: the quote itself is unchanged.
        $touch = fn (self $mission) => SalesDocument::query()->whereKey($mission->sales_document_id)->update(['updated_at' => now()]);
        static::saved($touch);
        static::deleted($touch);
    }

    /**
     * @return BelongsTo<SalesDocument, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tasks' => 'array'];
    }
}
