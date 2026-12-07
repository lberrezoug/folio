<?php

namespace App\Models;

use App\Support\Crm\EmailIndex;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Secondary e-mail address of a contact. Encrypted like the main address and
 * found through its blind index (EmailIndex), unique across all contacts.
 *
 * @property int $id
 * @property int $contact_id
 * @property string $email
 * @property string $email_hash
 * @property-read Contact $contact
 */
#[Fillable(['email'])]
class ContactEmail extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $secondary): void {
            $secondary->email = EmailIndex::normalize($secondary->email);
            $secondary->email_hash = EmailIndex::hash($secondary->email);
        });
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['email' => 'encrypted'];
    }
}
