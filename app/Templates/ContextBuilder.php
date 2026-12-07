<?php

namespace App\Templates;

use App\Enums\MissionSheetKind;
use App\Enums\SalesDocumentType;
use App\Models\AcceptanceReport;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\InterventionReport;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\MissionSheet;
use App\Models\SalesDocument;
use App\Settings\IdentitySettings;
use App\Support\AmountInWords;
use App\Support\Duration;
use App\Support\Locales;
use App\Support\Money;
use App\Support\WeeklyProgress;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;

/**
 * Builds the template contexts. Everything is formatted here: the result
 * contains only arrays of strings, never a model or a BigDecimal.
 */
final class ContextBuilder
{
    public function __construct(private readonly IdentitySettings $identity) {}

    /**
     * Context without a client: texts that only use the provider's
     * identity (general terms).
     *
     * @return array<string, array<string, string>>
     */
    public function forSettings(): array
    {
        return ['parametres' => $this->parametres()];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forCompany(Company $company, ?Contact $contact = null): array
    {
        return [
            'parametres' => $this->parametres(),
            'entreprise' => [
                'raison_sociale' => $company->legal_name,
                'forme' => Locales::forDocuments(fn (): string => $company->legal_form?->getLabel() ?? ''),
                'adresse' => $company->address ?? '',
                'nif' => $company->nif ?? '',
                'rc' => $company->rc ?? '',
                'nis' => $company->nis ?? '',
            ],
            'contact' => [
                'prenom' => $contact->first_name ?? '',
                'nom' => $contact->last_name ?? '',
                'fonction' => $contact->job_title ?? '',
                'email' => $contact->email ?? '',
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forSalesDocument(SalesDocument $document): array
    {
        return $this->forCompany($document->company, $document->contact) + [
            'devis' => $this->devis($document),
            'mission' => [
                'intitule' => $document->subject,
                'date_debut' => '',
                'date_fin' => '',
                'livrables' => '',
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forInvoice(Invoice $invoice): array
    {
        return $this->forCompany($invoice->company, $invoice->contact) + [
            'facture' => [
                'numero' => $invoice->number ?? '',
                'total' => Money::format($invoice->total),
                'total_en_lettres' => AmountInWords::in(app()->getLocale(), $invoice->total),
                'date' => self::date($invoice->issued_on),
                'echeance' => self::date($invoice->due_on),
                'restant_du' => Money::format($invoice->remaining()),
            ],
        ];
    }

    /**
     * Context of a dunning: the invoice and the number of days overdue.
     *
     * @return array<string, array<string, string>>
     */
    public function forDunning(Invoice $invoice, CarbonImmutable $today): array
    {
        return $this->forInvoice($invoice) + [
            'relance' => [
                'jours_retard' => (string) max(0, (int) $invoice->due_on?->diffInDays($today, false)),
            ],
        ];
    }

    /**
     * Context of a mission: linked client, quote and contract (empty if they
     * are missing), mission. Basis for acceptance reports, reports and progress updates.
     *
     * @return array<string, array<string, string>>
     */
    public function forMission(Mission $mission): array
    {
        $contract = $mission->contract;

        return $this->forCompany($mission->company, $mission->contact) + [
            'devis' => $this->devis($mission->quote),
            'contrat' => [
                'numero' => $contract->number ?? '',
                'titre' => $contract->title ?? '',
                'date_debut' => self::date($contract?->starts_on),
                'date_fin' => self::date($contract?->ends_on),
                'montant' => $contract?->amount !== null ? Money::format($contract->amount) : '',
                'parent_numero' => '',
            ],
            'mission' => [
                'intitule' => $mission->title,
                'date_debut' => self::date($mission->starts_on),
                'date_fin' => self::date($mission->planned_end_on),
                'livrables' => '',
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forAcceptanceReport(AcceptanceReport $report): array
    {
        $context = $this->forMission($report->mission);
        $context['mission']['livrables'] = $report->deliverables;

        return $context + [
            'pv' => [
                'date_livraison' => self::date($report->delivered_on),
                'livrables' => $report->deliverables,
                'decision' => Locales::forDocuments(fn (): string => $report->decision?->getLabel() ?? ''),
                'reserves' => $report->reserves ?? '',
                'date_levee' => self::date($report->reserves_due_on),
                'date_signature' => self::date($report->signed_on),
            ],
        ];
    }

    /**
     * Minutes of a meeting: company and contact of the interaction plus the structured minutes.
     *
     * @return array<string, array<string, string>>
     */
    public function forMeetingMinutes(Interaction $interaction): array
    {
        /** @var array<string, mixed> $minutes */
        $minutes = $interaction->minutes ?? [];
        $text = fn (string $key): string => is_string($minutes[$key] ?? null) ? $minutes[$key] : '';

        $lines = function (string $key, Closure $format) use ($minutes): string {
            $rows = is_array($minutes[$key] ?? null) ? $minutes[$key] : [];

            return implode("\n", array_values(array_filter(array_map(
                fn (mixed $row): string => is_array($row) ? $format($row) : '',
                $rows,
            ), fn (string $line): bool => $line !== '')));
        };

        $value = fn (array $row, string $key): string => is_string($row[$key] ?? null) ? $row[$key] : '';

        return $this->forCompany($interaction->company, $interaction->contact) + [
            'rdv' => [
                'date' => self::date($interaction->occurred_at),
                'participants' => $lines('participants', fn (array $row): string => $value($row, 'name').($value($row, 'role') !== '' ? ' ('.$value($row, 'role').')' : '')),
                'contexte' => $text('context'),
                'besoin' => $text('need'),
                'objectif' => $text('goal'),
                'contraintes' => $text('constraints'),
                'prochaine_etape' => $text('next_step'),
                'decisions' => $lines('decisions', fn (array $row): string => $value($row, 'text')),
                'actions' => $lines('actions', fn (array $row): string => implode(' - ', array_filter([
                    $value($row, 'what'),
                    $value($row, 'owner'),
                    $value($row, 'due_on') !== '' ? self::date(CarbonImmutable::parse($value($row, 'due_on'))) : '',
                ], fn (string $part): bool => $part !== ''))),
            ],
        ];
    }

    /**
     * Mission sheet: the mission context plus what was entered in the form (group depends on the kind).
     *
     * @return array<string, array<string, string>>
     */
    public function forMissionSheet(MissionSheet $sheet): array
    {
        /** @var array<string, mixed> $data */
        $data = $sheet->data;
        $text = fn (string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
        $date = fn (string $key): string => self::date(is_string($data[$key] ?? null) && $data[$key] !== '' ? CarbonImmutable::parse($data[$key]) : null);
        $mark = fn (string $key): string => filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOLEAN) ? '[x]' : '[ ]';

        $group = match ($sheet->kind) {
            MissionSheetKind::Kickoff => ['fiche' => [
                'contact_principal' => $text('main_contact'),
                'decideur' => $text('decision_maker'),
                'contact_operationnel' => $text('operational_contact'),
                'acces' => $text('access_provided'),
                'date_demarrage' => $date('start_date'),
                'date_livraison_prevue' => $date('planned_delivery_date'),
                'point_hebdo' => $text('weekly_update'),
            ]],
            MissionSheetKind::Delivery => ['livraison' => [
                'date' => $date('delivered_on'),
                'destinataire' => $text('recipient'),
                'livrables' => $this->deliverables($data['deliverables'] ?? []),
                'reunion' => $date('review_on'),
                'delai' => (string) (is_numeric($data['acceptance_days'] ?? null) && (int) $data['acceptance_days'] >= 1 ? (int) $data['acceptance_days'] : 5),
                'remarques' => $text('notes'),
            ]],
            MissionSheetKind::Closing => ['cloture' => [
                'date' => $date('closed_on'),
                'acces' => $mark('access_revoked'),
                'donnees' => $mark('data_deleted'),
                'documents' => $mark('documents_handed'),
                'bilan' => $mark('review_held'),
                'suite_envoyee' => $mark('followup_sent'),
                'suite' => $text('followup_notes'),
                'remarques' => $text('remarks'),
            ]],
        };

        return $this->forMission($sheet->mission) + $group;
    }

    /**
     * One line per deliverable: "label" or "label (quantity)".
     */
    private function deliverables(mixed $rows): string
    {
        if (! is_array($rows)) {
            return '';
        }

        $lines = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['label'] ?? null)) {
                continue;
            }

            $quantity = is_string($row['quantity'] ?? null) && $row['quantity'] !== '' ? ' ('.$row['quantity'].')' : '';
            $lines[] = $row['label'].$quantity;
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forWeeklyProgress(Mission $mission, WeeklyProgress $progress): array
    {
        return $this->forMission($mission) + [
            'avancement' => [
                'semaine' => self::date($progress->weekStart),
                'realise' => $progress->done === [] ? '—' : implode("\n", $progress->done),
                'prevu' => $progress->planned === [] ? '—' : implode("\n", $progress->planned),
                'pourcentage' => (string) $progress->percent,
                'livraison_prevue' => self::date($mission->planned_end_on),
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function forInterventionReport(InterventionReport $report): array
    {
        return $this->forMission($report->mission) + [
            'rapport' => [
                'date' => self::date($report->intervened_on),
                'site' => $report->site ?? '',
                'heure_arrivee' => $report->arrived_at ?? '',
                'heure_depart' => $report->left_at ?? '',
                'demande' => $report->request,
                'travaux' => $report->work_done,
                'materiel' => $report->materials ?? '',
                'resultat' => Locales::forDocuments(fn (): string => $report->result->getLabel()),
                'recommandations' => $report->recommendations ?? '',
                'duree_facturee' => $report->billed_minutes !== null ? Duration::hours($report->billed_minutes) : '',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function devis(?SalesDocument $document): array
    {
        if ($document === null) {
            return array_fill_keys(['numero', 'objet', 'total', 'total_en_lettres', 'date', 'date_validite', 'libelle', 'conditions'], '');
        }

        $number = $document->number;
        $label = $document->type === SalesDocumentType::Quote ? 'client_documents.context.the_quote' : 'client_documents.context.the_proforma';

        return [
            'numero' => $number ?? '',
            'objet' => $document->subject,
            'total' => Money::format($document->total),
            'total_en_lettres' => AmountInWords::in(app()->getLocale(), $document->total),
            'date' => self::date($document->issued_on),
            'date_validite' => self::date($document->valid_until),
            'libelle' => $number !== null ? __($label, ['number' => $number]) : '',
            'conditions' => $document->payment_terms ?? '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function parametres(): array
    {
        $i = $this->identity;

        return [
            'prenom' => $i->first_name ?? '',
            'nom' => $i->last_name ?? '',
            'activite' => Locales::forDocuments(fn (): string => (string) $i->displayActivity()),
            'activite_code' => $i->main_activity ?? '',
            'adresse' => $i->address ?? '',
            'telephone' => $i->phone ?? '',
            'email' => $i->email ?? '',
            'site_web' => $i->website ?? '',
            'carte_ae' => $i->ae_card_number ?? '',
            'nif' => $i->nif ?? '',
            'banque' => $i->bank_name ?? '',
            'rib' => $i->rib ?? '',
            'mention_tva' => VariableCatalog::VAT_MENTION,
        ];
    }

    private static function date(?CarbonInterface $date): string
    {
        return $date?->format('d/m/Y') ?? '';
    }
}
