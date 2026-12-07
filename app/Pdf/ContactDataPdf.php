<?php

namespace App\Pdf;

use App\Models\Contact;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Compliance\ContactDataExport;
use App\Support\Locales;
use Carbon\CarbonImmutable;

/**
 * Reply to an access request: a contact's data as a PDF, to hand
 * over to them. Values escaped by the view.
 */
final class ContactDataPdf
{
    use BuildsLetterhead;

    public function __construct(
        private readonly IdentitySettings $identity,
        private readonly ContactDataExport $export,
    ) {}

    public function render(Contact $contact): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($contact): string {
            return app(DompdfRenderer::class)->render($this->html($contact));
        }, Locales::forClient($contact->locale, $contact->company->locale));
    }

    public function html(Contact $contact): string
    {
        // Client documents are always in the documents language (config locales.documents).
        return Locales::forDocuments(function () use ($contact): string {
            $data = $this->export->data($contact);
            $person = $data['contact'];

            return view('pdf.contact-data', $this->letterhead() + [
                'isDraft' => false,
                'date' => CarbonImmutable::today()->format('d/m/Y'),
                'fullName' => trim(($person['prenom'] ?? '').' '.$person['nom']),
                'identity' => [
                    'Prénom' => $person['prenom'] ?? '—',
                    'Nom' => $person['nom'],
                    'Fonction' => $person['fonction'] ?? '—',
                    'E-mail' => $person['email'] ?? '—',
                    'Téléphone' => $person['telephone'] ?? '—',
                    'Entreprise' => $person['entreprise'],
                    'Fiche créée le' => $person['cree_le'] ?? '—',
                ],
                'interactions' => $data['echanges'],
                'opportunities' => $data['opportunites'],
                'documents' => $data['documents'],
            ])->render();
        }, Locales::forClient($contact->locale, $contact->company->locale));
    }

    public function filename(Contact $contact): string
    {
        return $this->export->filename($contact, 'pdf');
    }
}
