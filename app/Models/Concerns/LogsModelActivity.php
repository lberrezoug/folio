<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Activity log of business models. Encrypted fields (list
 * `$sensitiveAttributes`, to be declared in each model, even if empty) are never copied into the log,
 * which is not encrypted: only the names of the modified fields are noted, under
 * `champs_chiffres`.
 */
trait LogsModelActivity
{
    use LogsActivity {
        buildChanges as protected buildChangesWithoutSensitive;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('crm')
            ->logFillable()
            ->logOnly($this->extraLoggedAttributes())
            ->logOnlyDirty()
            ->logExcept($this->sensitiveAttributes())
            ->setDescriptionForEvent(fn (string $event): string => match ($event) {
                'created' => 'Création',
                'updated' => 'Modification',
                'deleted' => 'Suppression',
                'restored' => 'Restauration',
                default => $event,
            });
    }

    /**
     * @return list<string>
     */
    public function sensitiveAttributes(): array
    {
        return $this->sensitiveAttributes;
    }

    /**
     * Attributes outside $fillable to log as well (status, number...), to be overridden in the model.
     *
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->buildChangesWithoutSensitive($processingEvent);

        $touched = match ($processingEvent) {
            'created' => array_keys(array_filter(
                $this->only($this->sensitiveAttributes()),
                fn (mixed $value): bool => $value !== null && $value !== '',
            )),
            'updated' => array_values(array_intersect($this->sensitiveAttributes(), array_keys($this->getChanges()))),
            default => [],
        };

        if ($touched !== []) {
            $changes['champs_chiffres'] = $touched;
        }

        return $changes;
    }
}
