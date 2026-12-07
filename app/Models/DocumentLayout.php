<?php

namespace App\Models;

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Models\Concerns\LogsModelActivity;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Layouts\Free\FreeDesignCast;
use App\Support\Layouts\LayoutOptions;
use Database\Factories\DocumentLayoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Saved presentation of quotes, proformas, invoices and credit notes. It changes how a
 * document looks, never what it says.
 *
 * @property int $id
 * @property string $name
 * @property LayoutStyle $base_style
 * @property array<string, mixed>|null $options
 * @property FreeDesign|null $free_design
 */
#[Fillable(['name', 'base_style', 'options', 'free_design'])]
class DocumentLayout extends Model
{
    /** @use HasFactory<DocumentLayoutFactory> */
    use HasFactory, LogsModelActivity;

    private const DEFAULTS_TABLE = 'document_layout_defaults';

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    public static function defaultFor(LayoutDocumentType $type): ?self
    {
        $id = DB::table(self::DEFAULTS_TABLE)->where('document_type', $type->value)->value('document_layout_id');

        return $id === null ? null : self::query()->find($id);
    }

    public function makeDefaultFor(LayoutDocumentType $type): void
    {
        DB::table(self::DEFAULTS_TABLE)->updateOrInsert(
            ['document_type' => $type->value],
            ['document_layout_id' => $this->id],
        );
    }

    /**
     * @return list<string> values of LayoutDocumentType using this layout by default
     */
    public function defaultTypes(): array
    {
        return array_values(DB::table(self::DEFAULTS_TABLE)->where('document_layout_id', $this->id)
            ->orderBy('document_type')->pluck('document_type')->map(fn (mixed $type): string => (string) $type)->all());
    }

    /**
     * Makes this layout the default of exactly these document types.
     *
     * @param  list<LayoutDocumentType>  $types
     */
    public function syncDefaults(array $types): void
    {
        DB::transaction(function () use ($types): void {
            DB::table(self::DEFAULTS_TABLE)->where('document_layout_id', $this->id)->delete();

            foreach ($types as $type) {
                $this->makeDefaultFor($type);
            }
        });
    }

    public function layoutOptions(): LayoutOptions
    {
        return LayoutOptions::fromArray($this->options ?? []);
    }

    /** Design of the free style; null for the other styles or when the stored one is no longer valid. */
    public function freeDesign(): ?FreeDesign
    {
        return $this->free_design;
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'base_style' => LayoutStyle::class,
            'options' => 'array',
            'free_design' => FreeDesignCast::class,
        ];
    }
}
