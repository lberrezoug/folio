<?php

namespace App\Templates;

use App\Enums\TemplateType;

/**
 * Documented template variables: what can be written between {{ }}.
 * Single source for the in-interface help, the sample context and the tests.
 */
final class VariableCatalog
{
    public const VAT_MENTION = 'TVA non applicable — auto-entrepreneur soumis à l\'IFU';

    /**
     * @return array<string, array<string, array{label: string, example: string}>>
     */
    public static function groups(): array
    {
        return [
            'parametres' => [
                'prenom' => ['label' => __('variables.labels.provider_first_name'), 'example' => 'Karim'],
                'nom' => ['label' => __('variables.labels.provider_last_name'), 'example' => 'Benali'],
                'activite' => ['label' => __('variables.labels.activity'), 'example' => 'Développement informatique'],
                'activite_code' => ['label' => __('variables.labels.activity_code'), 'example' => '020100'],
                'adresse' => ['label' => __('variables.labels.provider_address'), 'example' => '12 rue Didouche Mourad, Alger'],
                'telephone' => ['label' => __('variables.labels.provider_phone'), 'example' => '0555 12 34 56'],
                'email' => ['label' => __('variables.labels.provider_email'), 'example' => 'contact@exemple.dz'],
                'site_web' => ['label' => __('variables.labels.provider_website'), 'example' => 'exemple.dz'],
                'carte_ae' => ['label' => __('variables.labels.ae_card_number'), 'example' => '16/00-1234567A00'],
                'nif' => ['label' => __('variables.labels.provider_nif'), 'example' => '000016123456789'],
                'banque' => ['label' => __('variables.labels.bank'), 'example' => 'Banque Exemple'],
                'rib' => ['label' => __('variables.labels.rib'), 'example' => '00700000000000000000'],
                'mention_tva' => ['label' => __('variables.labels.vat_mention'), 'example' => self::VAT_MENTION],
            ],
            'entreprise' => [
                'raison_sociale' => ['label' => __('variables.labels.client_legal_name'), 'example' => 'Société Exemple'],
                'forme' => ['label' => __('variables.labels.legal_form'), 'example' => 'SARL'],
                'adresse' => ['label' => __('variables.labels.client_address'), 'example' => '5 boulevard des Martyrs, Oran'],
                'nif' => ['label' => __('variables.labels.client_nif'), 'example' => '099916000000001'],
                'rc' => ['label' => __('variables.labels.trade_register_number'), 'example' => '16/00-0000000B00'],
                'nis' => ['label' => __('variables.labels.client_nis'), 'example' => '099916000000002'],
            ],
            'contact' => [
                'prenom' => ['label' => __('variables.labels.contact_first_name'), 'example' => 'Amine'],
                'nom' => ['label' => __('variables.labels.contact_last_name'), 'example' => 'Haddad'],
                'fonction' => ['label' => __('variables.labels.contact_role'), 'example' => 'Directeur des systèmes d\'information'],
                'email' => ['label' => __('variables.labels.contact_email'), 'example' => 'a.haddad@exemple.dz'],
            ],
            'devis' => [
                'numero' => ['label' => __('variables.labels.quote_number'), 'example' => 'DEV-2026-001'],
                'objet' => ['label' => __('variables.labels.subject'), 'example' => 'Audit de l\'infrastructure réseau'],
                'total' => ['label' => __('variables.labels.total'), 'example' => '150 000,00 DA'],
                'total_en_lettres' => ['label' => __('variables.labels.total_in_words'), 'example' => 'cent cinquante mille dinars algériens'],
                'date' => ['label' => __('variables.labels.issue_date'), 'example' => '15/06/2026'],
                'date_validite' => ['label' => __('variables.labels.validity_end_date'), 'example' => '15/07/2026'],
                'libelle' => ['label' => __('variables.labels.quote_reference'), 'example' => 'le devis DEV-2026-001'],
                'conditions' => ['label' => __('variables.labels.payment_terms'), 'example' => 'Acompte de 40 % à la commande, solde à la réception'],
            ],
            'facture' => [
                'numero' => ['label' => __('variables.labels.invoice_number'), 'example' => 'FAC-2026-001'],
                'total' => ['label' => __('variables.labels.total'), 'example' => '150 000,00 DA'],
                'total_en_lettres' => ['label' => __('variables.labels.total_in_words'), 'example' => 'cent cinquante mille dinars algériens'],
                'date' => ['label' => __('variables.labels.issue_date'), 'example' => '15/06/2026'],
                'echeance' => ['label' => __('variables.labels.due_date'), 'example' => '15/07/2026'],
                'restant_du' => ['label' => __('variables.labels.balance_due'), 'example' => '90 000,00 DA'],
            ],
            'relance' => [
                'jours_retard' => ['label' => __('variables.labels.invoice_days_late'), 'example' => '6'],
            ],
            'contrat' => [
                'numero' => ['label' => __('variables.labels.contract_number'), 'example' => 'CTR-2026-001'],
                'titre' => ['label' => __('variables.labels.title'), 'example' => 'Contrat de prestation de services'],
                'date_debut' => ['label' => __('variables.labels.start_date'), 'example' => '01/07/2026'],
                'date_fin' => ['label' => __('variables.labels.end_date'), 'example' => '30/09/2026'],
                'montant' => ['label' => __('variables.labels.amount'), 'example' => '150 000,00 DA'],
                'parent_numero' => ['label' => __('variables.labels.parent_contract_number'), 'example' => 'CTR-2026-001'],
            ],
            'mission' => [
                'intitule' => ['label' => __('variables.labels.mission_title'), 'example' => 'Audit de l\'infrastructure réseau'],
                'date_debut' => ['label' => __('variables.labels.start_date'), 'example' => '01/07/2026'],
                'date_fin' => ['label' => __('variables.labels.end_date'), 'example' => '30/09/2026'],
                'livrables' => ['label' => __('variables.labels.deliverables'), 'example' => 'Rapport d\'audit et plan d\'action'],
            ],
            'pv' => [
                'date_livraison' => ['label' => __('variables.labels.delivery_date'), 'example' => '20/09/2026'],
                'livrables' => ['label' => __('variables.labels.deliverables_per_line'), 'example' => "Rapport d'audit\nPlan d'action"],
                'decision' => ['label' => __('variables.labels.client_decision'), 'example' => 'Réception sans réserve'],
                'reserves' => ['label' => __('variables.labels.reservations'), 'example' => ''],
                'date_levee' => ['label' => __('variables.labels.reservations_deadline'), 'example' => ''],
                'date_signature' => ['label' => __('variables.labels.signature_date'), 'example' => '25/09/2026'],
            ],
            'rapport' => [
                'date' => ['label' => __('variables.labels.intervention_date'), 'example' => '12/09/2026'],
                'site' => ['label' => __('variables.labels.site'), 'example' => 'Siège, Oran'],
                'heure_arrivee' => ['label' => __('variables.labels.arrival_time'), 'example' => '09:00'],
                'heure_depart' => ['label' => __('variables.labels.departure_time'), 'example' => '12:30'],
                'demande' => ['label' => __('variables.labels.request_reason'), 'example' => 'Panne du réseau du 2e étage'],
                'travaux' => ['label' => __('variables.labels.work_done'), 'example' => 'Remplacement du commutateur'],
                'materiel' => ['label' => __('variables.labels.materials_used'), 'example' => "Commutateur 24 ports\nCordons RJ45 x4"],
                'resultat' => ['label' => __('variables.labels.result'), 'example' => 'Résolu'],
                'recommandations' => ['label' => __('variables.labels.recommendations'), 'example' => 'Prévoir un commutateur de secours'],
                'duree_facturee' => ['label' => __('variables.labels.billed_duration'), 'example' => '3 h 30'],
            ],
            'fiche' => [
                'contact_principal' => ['label' => __('variables.labels.kickoff_main_contact'), 'example' => 'Mme Benali, 0555 00 00 00'],
                'decideur' => ['label' => __('variables.labels.kickoff_decision_maker'), 'example' => 'M. Haddad, directeur'],
                'contact_operationnel' => ['label' => __('variables.labels.kickoff_operational_contact'), 'example' => 'M. Amrani, responsable informatique'],
                'acces' => ['label' => __('variables.labels.kickoff_access'), 'example' => "Compte VPN\nBadge d'accès"],
                'date_demarrage' => ['label' => __('variables.labels.kickoff_start_date'), 'example' => '20/09/2026'],
                'date_livraison_prevue' => ['label' => __('variables.labels.kickoff_planned_delivery'), 'example' => '30/10/2026'],
                'point_hebdo' => ['label' => __('variables.labels.kickoff_weekly_update'), 'example' => 'Jeudi 10 h'],
            ],
            'rdv' => [
                'date' => ['label' => __('variables.labels.meeting_date'), 'example' => '12/09/2026'],
                'participants' => ['label' => __('variables.labels.meeting_participants'), 'example' => "Amine Haddad (DSI)\nLeila Benali (achats)"],
                'contexte' => ['label' => __('variables.labels.meeting_context'), 'example' => 'Parc de 40 postes, pannes fréquentes'],
                'besoin' => ['label' => __('variables.labels.meeting_need'), 'example' => 'Fiabiliser le réseau'],
                'objectif' => ['label' => __('variables.labels.meeting_goal'), 'example' => 'Zéro coupure avant fin octobre'],
                'contraintes' => ['label' => __('variables.labels.meeting_constraints'), 'example' => 'Budget serré, intervention hors horaires'],
                'prochaine_etape' => ['label' => __('variables.labels.meeting_next_step'), 'example' => 'Proposition envoyée le 20/09'],
                'decisions' => ['label' => __('variables.labels.meeting_decisions'), 'example' => 'Audit réseau validé'],
                'actions' => ['label' => __('variables.labels.meeting_actions'), 'example' => 'Envoyer la proposition - moi - 20/09/2026'],
            ],
            'livraison' => [
                'date' => ['label' => __('variables.labels.delivery_sheet_date'), 'example' => '14/09/2026'],
                'destinataire' => ['label' => __('variables.labels.delivery_sheet_recipient'), 'example' => 'Mme Benali'],
                'livrables' => ['label' => __('variables.labels.deliverables_per_line'), 'example' => "Rapport d'audit\nPlan d'action (2)"],
                'reunion' => ['label' => __('variables.labels.delivery_sheet_review'), 'example' => '20/09/2026'],
                'delai' => ['label' => __('variables.labels.delivery_sheet_days'), 'example' => '5'],
                'remarques' => ['label' => __('variables.labels.delivery_sheet_notes'), 'example' => 'Remis sur site'],
            ],
            'cloture' => [
                'date' => ['label' => __('variables.labels.closing_date'), 'example' => '25/10/2026'],
                'acces' => ['label' => __('variables.labels.closing_access'), 'example' => '[x]'],
                'donnees' => ['label' => __('variables.labels.closing_data'), 'example' => '[x]'],
                'documents' => ['label' => __('variables.labels.closing_documents'), 'example' => '[x]'],
                'bilan' => ['label' => __('variables.labels.closing_review'), 'example' => '[ ]'],
                'suite_envoyee' => ['label' => __('variables.labels.closing_followup_sent'), 'example' => '[ ]'],
                'suite' => ['label' => __('variables.labels.closing_followup'), 'example' => 'Accompagnement mensuel'],
                'remarques' => ['label' => __('variables.labels.closing_notes'), 'example' => ''],
            ],
            'avancement' => [
                'semaine' => ['label' => __('variables.labels.week_monday'), 'example' => '14/09/2026'],
                'realise' => ['label' => __('variables.labels.tasks_done'), 'example' => "Inventaire du parc\nAnalyse des flux"],
                'prevu' => ['label' => __('variables.labels.tasks_planned'), 'example' => "Rédaction du rapport\nRestitution"],
                'pourcentage' => ['label' => __('variables.labels.overall_progress'), 'example' => '60'],
                'livraison_prevue' => ['label' => __('variables.labels.planned_delivery'), 'example' => '30/09/2026'],
            ],
        ];
    }

    /**
     * French label of each category, for display only.
     *
     * @return array<string, string>
     */
    public static function groupLabels(): array
    {
        return [
            'parametres' => __('variables.groups.settings'),
            'entreprise' => __('variables.groups.company'),
            'contact' => __('variables.groups.contact'),
            'devis' => __('variables.groups.quote'),
            'facture' => __('variables.groups.invoice'),
            'relance' => __('variables.groups.reminder'),
            'contrat' => __('variables.groups.contract'),
            'mission' => __('variables.groups.mission'),
            'pv' => __('variables.groups.acceptance_report'),
            'rapport' => __('variables.groups.intervention_report'),
            'rdv' => __('variables.groups.meeting_minutes'),
            'fiche' => __('variables.groups.kickoff_sheet'),
            'livraison' => __('variables.groups.delivery_sheet'),
            'cloture' => __('variables.groups.closing_sheet'),
            'avancement' => __('variables.groups.progress'),
        ];
    }

    /** What is written in the template for a variable: {{ categorie.variable }}. */
    public static function snippet(string $group, string $variable): string
    {
        return '{'.'{ '.$group.'.'.$variable.' }'.'}';
    }

    /**
     * Categories highlighted for a template, based on its key. Settings,
     * company and contact are used everywhere. An unknown key (or not
     * yet entered) restricts nothing: all categories. Display
     * only: everything remains allowed at render time.
     *
     * @return list<string>
     */
    public static function categoriesFor(?TemplateType $type, ?string $key): array
    {
        $all = array_keys(self::groups());

        if ($key === null || $key === '') {
            return $all;
        }

        $extra = null;

        foreach (self::RELEVANCE_BY_KEY as $prefix => $categories) {
            if ($key === $prefix || str_starts_with($key, $prefix.'-')) {
                $extra = $categories;

                break;
            }
        }

        if ($extra === null) {
            return $all;
        }

        $wanted = [...self::ALWAYS_RELEVANT, ...$extra];

        return array_values(array_filter($all, fn (string $group): bool => in_array($group, $wanted, true)));
    }

    /** Categories useful to all templates. */
    private const ALWAYS_RELEVANT = ['parametres', 'entreprise', 'contact'];

    /**
     * Additional categories, per template key (or key prefix). Keys are
     * those of the commercial kit; the first matching prefix wins.
     */
    private const RELEVANCE_BY_KEY = [
        'prospection' => [],
        'recommandation' => [],
        'temoignage' => [],
        'rdv' => ['rdv'],
        'cgp' => [],
        'proposition' => ['devis'],
        'envoi' => ['devis'],
        'avancement' => ['mission', 'avancement'],
        'relance' => ['facture', 'relance'],
        'mise' => ['facture', 'relance'],
        'pv' => ['pv', 'mission', 'contrat'],
        'rapport' => ['rapport', 'mission'],
        'note' => ['livraison', 'mission'],
        'releve' => ['mission', 'contrat'],
        'fiche' => ['fiche', 'mission', 'contrat'],
        'cloture' => ['cloture', 'mission', 'contrat'],
    ];

    /**
     * Full sample context: the `example` values of each variable.
     *
     * @return array<string, array<string, string>>
     */
    public static function sample(): array
    {
        return array_map(
            fn (array $variables): array => array_map(fn (array $v): string => $v['example'], $variables),
            self::groups(),
        );
    }
}
