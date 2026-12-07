<?php

namespace App\Support\Compliance;

use App\Models\Contact;
use App\Models\Contract;
use App\Models\Interaction;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use App\Support\Money;

/**
 * Right of access (law 18-07): all the data Folio holds on a
 * contact, decrypted contact details included. Documents are only cited
 * by their reference: their content concerns the company, not the person.
 */
final class ContactDataExport
{
    /**
     * @return array{contact: array<string, mixed>, echanges: list<array{date: string, type: string, resume: string, compte_rendu: array<string, mixed>|null}>, opportunites: list<array<string, string|null>>, documents: list<array<string, string|null>>}
     */
    public function data(Contact $contact): array
    {
        $contact->loadMissing('company');

        return [
            'contact' => [
                'prenom' => $contact->first_name,
                'nom' => $contact->last_name,
                'fonction' => $contact->job_title,
                'email' => $contact->email,
                'telephone' => $contact->phone,
                'entreprise' => $contact->company->legal_name,
                'signataire' => (bool) $contact->is_signatory,
                'contact_facturation' => (bool) $contact->is_billing_contact,
                'cree_le' => $contact->created_at?->format('d/m/Y'),
            ],
            'echanges' => $contact->interactions()->orderBy('occurred_at')->get()
                ->map(fn (Interaction $interaction): array => [
                    'date' => $interaction->occurred_at->format('d/m/Y H:i'),
                    'type' => $interaction->type->getLabel(),
                    'resume' => (string) $interaction->summary,
                    'compte_rendu' => $interaction->minutes,
                ])->values()->all(),
            'opportunites' => Opportunity::withTrashed()->with('stage')->where('contact_id', $contact->id)->orderBy('id')->get()
                ->map(fn (Opportunity $opportunity): array => [
                    'titre' => $opportunity->title,
                    'etape' => $opportunity->stage->name,
                    'montant_estime' => $opportunity->estimated_amount ? Money::format($opportunity->estimated_amount) : null,
                ])->values()->all(),
            'documents' => $this->documents($contact),
        ];
    }

    public function json(Contact $contact): string
    {
        return json_encode($this->data($contact), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function filename(Contact $contact, string $extension): string
    {
        return "donnees-contact-{$contact->id}.{$extension}";
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function documents(Contact $contact): array
    {
        $invoices = Invoice::query()->where('contact_id', $contact->id)->whereNotNull('number')->orderBy('id')->get()
            ->map(fn (Invoice $invoice): array => [
                'type' => 'Facture',
                'numero' => $invoice->number,
                'date' => $invoice->issued_on?->format('d/m/Y'),
            ]);

        $salesDocuments = SalesDocument::query()->where('contact_id', $contact->id)->whereNotNull('number')->orderBy('id')->get()
            ->map(fn (SalesDocument $document): array => [
                'type' => $document->type->getLabel(),
                'numero' => $document->number,
                'date' => $document->issued_on?->format('d/m/Y'),
            ]);

        $contracts = Contract::query()->where('contact_id', $contact->id)->whereNotNull('number')->orderBy('id')->get()
            ->map(fn (Contract $contract): array => [
                'type' => 'Contrat',
                'numero' => $contract->number,
                'date' => $contract->issued_on?->format('d/m/Y'),
            ]);

        return [...$invoices->all(), ...$salesDocuments->all(), ...$contracts->all()];
    }
}
