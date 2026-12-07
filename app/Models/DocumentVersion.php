<?php

namespace App\Models;

use App\Exceptions\DocumentException;
use App\Exceptions\LockedDocumentException;
use Carbon\CarbonImmutable;
use Database\Factories\DocumentVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Finalized version of a document: blocks, pricing and PDF frozen. Nothing in it changes,
 * except the record of sending; it is never deleted.
 *
 * @property int $id
 * @property int $document_id
 * @property int $version
 * @property list<array{type: string, data: array<string, mixed>}> $blocks
 * @property array<string, mixed>|null $pricing
 * @property string $pdf_path
 * @property string $pdf_sha256
 * @property int $pdf_size
 * @property int $page_count
 * @property string $engine
 * @property CarbonImmutable $finalized_at
 * @property int|null $finalized_by
 * @property CarbonImmutable|null $sent_at
 * @property string|null $sent_to
 * @property-read Document $document
 * @property-read User|null $author
 */
#[Fillable([
    'version', 'blocks', 'pricing', 'pdf_path', 'pdf_sha256', 'pdf_size', 'page_count', 'engine',
    'finalized_at', 'finalized_by',
])]
class DocumentVersion extends Model
{
    /** @use HasFactory<DocumentVersionFactory> */
    use HasFactory;

    private const SENDING_ATTRIBUTES = ['sent_at', 'sent_to', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if (array_diff(array_keys($version->getDirty()), self::SENDING_ATTRIBUTES) !== []) {
                throw LockedDocumentException::locked($version->label(), feminine: true);
            }
        });

        static::deleting(function (self $version): void {
            throw LockedDocumentException::locked($version->label(), feminine: true);
        });
    }

    public function label(): string
    {
        return 'La version '.$this->version;
    }

    /**
     * PDF content, after checking that it is the one that was finalized (SHA-256 hash).
     *
     * @throws DocumentException
     */
    public function readPdf(): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($this->pdf_path)) {
            throw DocumentException::fileMissing();
        }

        $bytes = (string) $disk->get($this->pdf_path);

        if (! hash_equals($this->pdf_sha256, hash('sha256', $bytes))) {
            throw DocumentException::fileAltered();
        }

        return $bytes;
    }

    /**
     * Name of the file handed to the customer: "Proposition-DEV-2026-014-v1.pdf".
     */
    public function filename(): string
    {
        $document = $this->document;
        $reference = $document->quote->number ?? (string) $document->id;

        // The quote number keeps its capitals; any other character becomes a hyphen.
        $reference = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $reference), '-');

        return $document->type->filePrefix()."-{$reference}-v{$this->version}.pdf";
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'blocks' => 'array',
            'pricing' => 'array',
            'pdf_size' => 'integer',
            'page_count' => 'integer',
            'finalized_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
