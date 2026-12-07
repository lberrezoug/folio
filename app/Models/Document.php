<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Exceptions\LockedDocumentException;
use App\Models\Concerns\HasDocumentLocale;
use App\Models\Concerns\LogsModelActivity;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Multi-page document (sales proposal...) made of blocks.
 *
 * The draft can be edited freely. Once finalized, only the status changes: reopening the
 * document as a draft prepares the next version, versions already finalized stay intact.
 *
 * @property int $id
 * @property DocumentType $type
 * @property DocumentStatus $status
 * @property string $title
 * @property int $company_id
 * @property int|null $contact_id
 * @property int|null $sales_document_id
 * @property int $template_id
 * @property int $template_version
 * @property list<array{type: string, data: array<string, mixed>}> $blocks
 * @property-read Company $company
 * @property-read Contact|null $contact
 * @property-read SalesDocument|null $quote
 * @property-read Template $template
 * @property-read Collection<int, DocumentVersion> $versions
 */
#[Fillable(['type', 'company_id', 'contact_id', 'sales_document_id', 'template_id', 'template_version', 'title', 'blocks'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasDocumentLocale, HasFactory, LogsModelActivity;

    private const STATE_ATTRIBUTES = ['status', 'updated_at'];

    /**
     * The log notes that the blocks changed, without copying their content.
     *
     * @var list<string>
     */
    protected array $sensitiveAttributes = ['blocks'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if ($document->getRawOriginal('status') === DocumentStatus::Draft->value || $document->getDirty() === []) {
                return;
            }

            if (array_diff(array_keys($document->getDirty()), self::STATE_ATTRIBUTES) !== []) {
                throw LockedDocumentException::locked($document->label(), feminine: true);
            }
        });

        static::deleting(function (self $document): void {
            if ($document->versions()->exists()) {
                throw LockedDocumentException::locked($document->label(), feminine: true);
            }
        });
    }

    public function label(): string
    {
        return $this->type->withArticle().' « '.$this->title.' »';
    }

    public function isLocked(): bool
    {
        return $this->status !== DocumentStatus::Draft;
    }

    public function latestVersion(): ?DocumentVersion
    {
        return $this->versions()->reorder()->orderByDesc('version')->first();
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['status'];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<SalesDocument, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    /**
     * @return BelongsTo<Template, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /**
     * @return HasMany<DocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderBy('version');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'template_version' => 'integer',
            'blocks' => 'array',
        ];
    }
}
