<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Contact;
use App\Support\Locales;

/**
 * Language of a client document: the language frozen on the document when it was
 * issued, else the contact's, else the company's, else the documents default.
 *
 * @property string|null $locale
 * @property-read Company $company
 * @property-read Contact|null $contact
 */
trait HasDocumentLocale
{
    public function documentLocale(): string
    {
        return Locales::forClient($this->locale, $this->contact?->locale, $this->company->locale);
    }
}
