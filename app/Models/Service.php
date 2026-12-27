<?php

namespace App\Models;

use App\Casts\AsBigDecimal;
use App\Enums\ServiceUnit;
use App\Models\Concerns\LogsModelActivity;
use Brick\Math\BigDecimal;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Catalog service, reused as a line template on quotes.
 * A service withdrawn from the offer is deactivated rather than deleted.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property ServiceUnit $unit
 * @property BigDecimal $unit_price
 * @property bool $is_active
 * @property array<string, array{name?: string|null, description?: string|null}>|null $translations other languages
 */
#[Fillable(['name', 'description', 'unit', 'unit_price', 'is_active', 'translations'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, LogsModelActivity;

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Name in a client language, else the name in the default language.
     */
    public function nameIn(string $locale): string
    {
        $name = $this->translations[$locale]['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? $name : $this->name;
    }

    public function descriptionIn(string $locale): ?string
    {
        $description = $this->translations[$locale]['description'] ?? null;

        return is_string($description) && trim($description) !== '' ? $description : $this->description;
    }

    /**
     * What a document line says: the name, then the description on the lines below.
     */
    public function lineTextIn(string $locale): string
    {
        return trim($this->nameIn($locale)."\n".trim((string) $this->descriptionIn($locale)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => ServiceUnit::class,
            'translations' => 'array',
            'unit_price' => AsBigDecimal::class,
            'is_active' => 'boolean',
        ];
    }
}
