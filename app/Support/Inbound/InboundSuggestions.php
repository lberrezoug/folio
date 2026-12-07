<?php

namespace App\Support\Inbound;

use App\Models\Company;
use App\Models\Contact;
use App\Models\InboundRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Companies whose contacts use the same e-mail domain as the request. Addresses
 * are encrypted, so the comparison is done in PHP (one business: a few hundred
 * contacts). Public webmail domains never suggest anything.
 */
final class InboundSuggestions
{
    private const PUBLIC_DOMAINS = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.fr', 'hotmail.com', 'hotmail.fr', 'outlook.com',
        'outlook.fr', 'live.com', 'live.fr', 'icloud.com', 'me.com', 'aol.com', 'gmx.com', 'gmx.fr', 'proton.me',
        'protonmail.com', 'laposte.net', 'orange.fr', 'free.fr', 'mail.com', 'yandex.com', 'ymail.com',
    ];

    /**
     * @return Collection<int, Company>
     */
    public static function companies(InboundRequest $request, int $limit = 5): Collection
    {
        $domain = Str::lower(Str::after($request->from_email, '@'));

        if ($domain === '' || in_array($domain, self::PUBLIC_DOMAINS, true)) {
            return new Collection;
        }

        $ids = Contact::query()->whereNull('anonymized_at')->whereNotNull('email')->get(['id', 'company_id', 'email'])
            ->filter(fn (Contact $contact): bool => Str::lower(Str::after((string) $contact->email, '@')) === $domain)
            ->pluck('company_id')->unique()->take($limit)->values()->all();

        return Company::query()->whereIn('id', $ids)->orderBy('legal_name')->get();
    }
}
