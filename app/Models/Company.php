<?php

namespace App\Models;

use App\Enums\CompanySource;
use App\Enums\LegalForm;
use App\Models\Concerns\LogsModelActivity;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Customer company or prospect: the customer record of the sales kit.
 * NIF and notes are encrypted in the database (`encrypted` cast).
 *
 * @property int $id
 * @property string $legal_name
 * @property string|null $locale language of documents and e-mails; null = documents default
 * @property LegalForm|null $legal_form
 * @property string|null $nif
 * @property CompanySource|null $source
 * @property bool $purchase_order_required
 * @property bool $proforma_required
 * @property int|null $observed_payment_days
 */
#[Fillable([
    'legal_name', 'legal_form', 'address', 'nif', 'rc', 'nis',
    'purchase_order_required', 'proforma_required', 'purchasing_process',
    'usual_payment_method', 'observed_payment_days', 'source', 'notes',
    'locale',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, LogsModelActivity, SoftDeletes;

    /** @var list<string> */
    protected array $sensitiveAttributes = ['nif', 'notes'];

    /**
     * @return HasMany<Contact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * @return HasMany<Interaction, $this>
     */
    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    /**
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->orderByDesc('id');
    }

    /**
     * @return HasMany<Mission, $this>
     */
    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class)->orderByDesc('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legal_form' => LegalForm::class,
            'source' => CompanySource::class,
            'nif' => 'encrypted',
            'notes' => 'encrypted',
            'purchase_order_required' => 'boolean',
            'proforma_required' => 'boolean',
            'observed_payment_days' => 'integer',
        ];
    }
}
