<?php

namespace App\Models;

use App\Models\Concerns\HasApiReference;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LogsModelActivity;
use App\Models\Concerns\ReportsApiRemoval;
use App\Support\Crm\EmailIndex;
use Carbon\CarbonImmutable;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Person at a company. E-mail and phone are encrypted in the database;
 * the e-mail is found through its blind index (email_hash, EmailIndex), like
 * secondary addresses (contact_emails).
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $locale language of documents and e-mails; null = the company language
 * @property string|null $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $email_hash
 * @property string|null $phone
 * @property string|null $job_title
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable|null $retention_flagged_at
 * @property-read string $full_name
 * @property-read Company $company
 * @property string $public_id
 * @property bool $is_signatory
 * @property bool $is_billing_contact
 * @property string|null $api_token_name token that created the contact through the API
 * @property CarbonImmutable|null $updated_at
 * @property-read ApiReference|null $apiReference
 */
#[Fillable(['company_id', 'first_name', 'last_name', 'job_title', 'email', 'phone', 'is_signatory', 'is_billing_contact', 'locale'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasApiReference, HasFactory, HasPublicId, LogsModelActivity, ReportsApiRemoval, SoftDeletes;

    /** @var list<string> */
    protected array $sensitiveAttributes = ['email', 'phone'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'api_token_name' => null,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $contact): void {
            if ($contact->isDirty('email') || ($contact->email_hash === null && filled($contact->email))) {
                $contact->email_hash = EmailIndex::hashOrNull($contact->email);
            }
        });
    }

    /**
     * Contact whose main or secondary address is this one (case-insensitive).
     */
    public static function findByEmail(string $email): ?self
    {
        $hash = EmailIndex::hash($email);

        return self::query()->where('email_hash', $hash)->first()
            ?? ContactEmail::query()->where('email_hash', $hash)->first()?->contact;
    }

    /**
     * @return HasMany<ContactEmail, $this>
     */
    public function secondaryEmails(): HasMany
    {
        return $this->hasMany(ContactEmail::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * @return HasMany<Interaction, $this>
     */
    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'is_signatory' => 'boolean',
            'is_billing_contact' => 'boolean',
            'anonymized_at' => 'immutable_datetime',
            'retention_flagged_at' => 'immutable_datetime',
        ];
    }
}
