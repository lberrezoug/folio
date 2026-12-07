<?php

namespace App\Support\Data;

use App\Actions\Billing\IssueCreditNote;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\RecordPayment;
use App\Actions\Documents\CreateDocument;
use App\Actions\Documents\SaveDocumentDraft;
use App\Actions\Missions\IssueMissionSheet;
use App\Actions\Sales\IssueSalesDocument;
use App\Enums\CompanySource;
use App\Enums\InteractionType;
use App\Enums\InterventionResult;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\MissionSheetKind;
use App\Enums\MissionStatus;
use App\Enums\PaymentMethod;
use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Enums\ServiceUnit;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\SalesDocument;
use App\Models\Service;
use App\Models\Template;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Entirely fictitious data of an event agency, to try Folio on an empty
 * database. It creates no account and changes no setting. Documents go through
 * the real actions, so they take real numbers: a data reset removes them.
 */
class DemoData
{
    /** A database with any of these rows is in use. */
    private const BUSINESS_TABLES = [
        'companies', 'contacts', 'opportunities', 'sales_documents', 'invoices', 'contracts', 'missions', 'document_counters',
    ];

    public function isAvailable(): bool
    {
        foreach (self::BUSINESS_TABLES as $table) {
            if (DB::table($table)->exists()) {
                return false;
            }
        }

        return true;
    }

    public function load(): void
    {
        DB::transaction(function (): void {
            if (! $this->isAvailable()) {
                throw new RuntimeException(__('data.demo.not_empty'));
            }

            if (! Template::query()->exists()) {
                Artisan::call('folio:templates:import');
            }

            $this->records();

            Artisan::call('folio:refresh-overdue-invoices');
            Artisan::call('folio:create-dunning-drafts');
        });
    }

    private function records(): void
    {
        $today = CarbonImmutable::today();

        $seminar = $this->service(__('demo.services.seminar'), ServiceUnit::Flat, '250000');
        $day = $this->service(__('demo.services.day'), ServiceUnit::Day, '40000');
        $this->service(__('demo.services.monthly'), ServiceUnit::Month, '90000');

        $atlas = $this->company('Atlas Logistique SPA', 'Zone industrielle, Rouiba', proforma: true);
        $numidia = $this->company('Numidia Pharma SPA', 'Route nationale 5, Boudouaou');
        $saphir = $this->company('Saphir Hôtellerie SARL', 'Front de mer, Oran');
        $tassili = $this->company('Tassili Énergie EURL', 'Hassi Messaoud');

        $karim = $this->contact($atlas, 'Karim', 'Haddad', __('demo.jobs.communication'), 'karim.haddad@atlas-logistique.test', main: true);
        $mohamed = $this->contact($numidia, 'Mohamed', 'Merabet', __('demo.jobs.hr'), 'm.merabet@numidia-pharma.test');
        $this->contact($saphir, 'Lotfi', 'Boudiaf', __('demo.jobs.owner'), 'lotfi@saphir-hotels.test');
        $this->contact($tassili, 'Rachid', 'Ouali', __('demo.jobs.ceo'), 'r.ouali@tassili-energie.test');

        // Stages may have been renamed: they are taken by position.
        $stages = PipelineStage::query()->orderBy('sort_order')->pluck('id')->values();

        foreach ([
            [0, $saphir, __('demo.opportunities.party'), '180000', 10, __('demo.actions.call'), $today->addDays(2)],
            [1, $tassili, __('demo.opportunities.convention'), '320000', 30, __('demo.actions.questions'), $today->subDay()],
            [2, $numidia, __('demo.opportunities.open_day'), '450000', 50, __('demo.actions.proposal'), $today],
            [3, $atlas, __('demo.opportunities.seminar'), '250000', 70, __('demo.actions.follow_up'), $today->addDays(5)],
        ] as [$position, $company, $title, $amount, $probability, $action, $date]) {
            Opportunity::query()->forceCreate([
                'company_id' => $company->id,
                'pipeline_stage_id' => $stages->get($position) ?? $stages->first(),
                'title' => $title, 'estimated_amount' => $amount, 'probability' => $probability,
                'next_action' => $action, 'next_action_date' => $date->toDateString(),
            ]);
        }

        // Sent quote, then a draft quote.
        $quote = $this->quote($atlas, __('demo.quotes.seminar'), [[$seminar, __('demo.quotes.seminar_line'), '1', '250000']]);
        app(IssueSalesDocument::class)->handle($quote);

        $this->quote($numidia, __('demo.quotes.open_day'), [
            [$day, __('demo.quotes.preparation'), '5', '40000'],
            [$day, __('demo.quotes.hosting'), '5', '40000'],
        ]);

        // Invoices: two paid, two overdue, one partially paid, one corrected by a credit note.
        $invoices = [];

        foreach ([
            [__('demo.invoices.february'), $atlas, $karim, '300000', 250, 'full'],
            [__('demo.invoices.march'), $numidia, $mohamed, '200000', 200, 'full'],
            [__('demo.invoices.evening'), $saphir, null, '180000', 60, 'late'],
            [__('demo.invoices.team_day'), $tassili, null, '120000', 40, 'late'],
            [__('demo.invoices.deposit'), $atlas, $karim, '125000', 20, 'partial'],
            [__('demo.invoices.to_correct'), $numidia, $mohamed, '90000', 10, 'credit'],
        ] as [$subject, $company, $contact, $amount, $age, $scenario]) {
            $invoice = $this->invoice($company, $contact, $subject, $amount, InvoiceType::Standard);
            app(IssueInvoice::class)->handle($invoice);

            // Backdated through the query builder (the model refuses to change an
            // issued invoice), never before the year of the number.
            $issued = $today->subDays($age)->max($today->startOfYear());
            DB::table('invoices')->where('id', $invoice->id)->update([
                'issued_on' => $issued->toDateString(),
                'due_on' => $issued->addDays($invoice->payment_term_days)->toDateString(),
            ]);
            $invoices[] = [$invoice->refresh(), $issued, $scenario];
        }

        foreach ($invoices as [$invoice, $issued, $scenario]) {
            match ($scenario) {
                'full' => app(RecordPayment::class)->handle($invoice, $issued->addDays(20)->min($today), (string) $invoice->total, PaymentMethod::Transfer, 'VIR-'.$invoice->id),
                'partial' => app(RecordPayment::class)->handle($invoice, $today->subDays(3)->max($issued), '50000', PaymentMethod::Transfer, 'VIR-ACOMPTE'),
                'credit' => app(IssueCreditNote::class)->handle($invoice, '30000', __('demo.credit_reason')),
                default => null,
            };
        }

        $this->invoice($atlas, $karim, __('demo.invoices.balance'), '125000', InvoiceType::Balance);

        $mission = Mission::query()->forceCreate([
            'sales_document_id' => $quote->id, 'company_id' => $atlas->id, 'title' => __('demo.quotes.seminar'),
            'status' => MissionStatus::InProgress, 'daily_rate' => '25000.00',
        ]);

        $this->missionDocuments($mission, $karim, $today);

        // Commercial proposal in draft, fully written, attached to the sent quote.
        $brochure = Template::query()->where('key', 'proposition-commerciale')->first();

        if ($brochure !== null) {
            $proposal = app(CreateDocument::class)->handle($quote->refresh(), $brochure, DemoProposal::title());
            app(SaveDocumentDraft::class)->handle($proposal, ['title' => DemoProposal::title(), 'blocks' => DemoProposal::blocks()]);
        }
    }

    /**
     * What a mission accumulates: an issued kick-off sheet, a delivery note in draft, a meeting with its minutes
     * and an intervention report with the materials used (no attachment: no file is invented).
     */
    private function missionDocuments(Mission $mission, Contact $contact, CarbonImmutable $today): void
    {
        $kickoff = $mission->sheets()->create(['kind' => MissionSheetKind::Kickoff, 'data' => [
            'main_contact' => $contact->full_name,
            'decision_maker' => __('demo.sheets.decision_maker'),
            'operational_contact' => __('demo.sheets.operational_contact'),
            'access_provided' => __('demo.sheets.access'),
            'start_date' => $today->subDays(30)->toDateString(),
            'planned_delivery_date' => $today->addDays(30)->toDateString(),
            'weekly_update' => __('demo.sheets.weekly_update'),
        ]]);
        app(IssueMissionSheet::class)->handle($kickoff);

        $mission->sheets()->create(['kind' => MissionSheetKind::Delivery, 'data' => [
            'delivered_on' => $today->toDateString(),
            'recipient' => $contact->full_name,
            'deliverables' => [['label' => __('demo.sheets.deliverable_program')], ['label' => __('demo.sheets.deliverable_budget'), 'quantity' => '1']],
            'review_on' => $today->addDays(7)->toDateString(),
            'acceptance_days' => 5,
        ]]);

        Interaction::query()->create([
            'contact_id' => $contact->id,
            'occurred_at' => $today->subDays(45)->setTime(10, 0),
            'type' => InteractionType::Meeting,
            'summary' => __('demo.meeting.summary'),
            'minutes' => [
                'context' => __('demo.meeting.context'),
                'need' => __('demo.meeting.need'),
                'goal' => __('demo.meeting.goal'),
                'constraints' => __('demo.meeting.constraints'),
                'next_step' => __('demo.meeting.next_step'),
                'participants' => [['name' => $contact->full_name, 'role' => $contact->job_title], ['name' => __('demo.meeting.participant_two'), 'role' => __('demo.meeting.participant_two_role')]],
                'decisions' => [['text' => __('demo.meeting.decision')]],
                'actions' => [['what' => __('demo.meeting.action'), 'owner' => __('demo.meeting.owner'), 'due_on' => $today->subDays(38)->toDateString()]],
            ],
        ]);

        $mission->interventionReports()->create([
            'intervened_on' => $today->subDays(10)->toDateString(),
            'site' => __('demo.report.site'),
            'arrived_at' => '09:00',
            'left_at' => '12:30',
            'request' => __('demo.report.request'),
            'work_done' => __('demo.report.work_done'),
            'materials' => __('demo.report.materials'),
            'result' => InterventionResult::Resolved,
            'recommendations' => __('demo.report.recommendations'),
            'billed_minutes' => 210,
        ]);
    }

    private function service(string $name, ServiceUnit $unit, string $price): Service
    {
        return Service::query()->forceCreate(['name' => $name, 'unit' => $unit, 'unit_price' => $price, 'is_active' => true])->refresh();
    }

    private function company(string $name, string $address, bool $proforma = false): Company
    {
        return Company::query()->forceCreate([
            'legal_name' => $name, 'address' => $address, 'locale' => app()->getLocale(), 'source' => CompanySource::cases()[0],
            'proforma_required' => $proforma, 'purchase_order_required' => false, 'usual_payment_method' => __('demo.payment_method'),
        ])->refresh();
    }

    private function contact(Company $company, string $first, string $last, string $job, string $email, bool $main = false): Contact
    {
        return Contact::query()->forceCreate([
            'company_id' => $company->id, 'first_name' => $first, 'last_name' => $last, 'job_title' => $job,
            'email' => $email, 'is_signatory' => $main, 'is_billing_contact' => $main,
        ])->refresh();
    }

    /**
     * @param  list<array{0: Service, 1: string, 2: string, 3: string}>  $lines
     */
    private function quote(Company $company, string $subject, array $lines): SalesDocument
    {
        $quote = SalesDocument::query()->forceCreate([
            'type' => SalesDocumentType::Quote, 'status' => SalesDocumentStatus::Draft,
            'company_id' => $company->id, 'subject' => $subject, 'validity_days' => 30, 'total' => '0.00',
        ])->refresh();

        foreach ($lines as $position => [$service, $description, $quantity, $price]) {
            $quote->lines()->create([
                'position' => $position, 'service_id' => $service->id, 'description' => $description,
                'quantity' => $quantity, 'unit' => $service->unit, 'unit_price' => $price,
            ]);
        }

        $quote->refreshTotal();

        return $quote;
    }

    private function invoice(Company $company, ?Contact $contact, string $subject, string $amount, InvoiceType $type): Invoice
    {
        $invoice = Invoice::query()->forceCreate([
            'type' => $type, 'status' => InvoiceStatus::Draft, 'company_id' => $company->id, 'contact_id' => $contact?->id,
            'subject' => $subject, 'payment_term_days' => 30, 'total' => '0.00', 'paid_total' => '0.00', 'credited_total' => '0.00',
        ])->refresh();

        $invoice->lines()->create([
            'position' => 0, 'description' => $subject, 'quantity' => '1', 'unit' => ServiceUnit::Flat, 'unit_price' => $amount,
        ]);
        $invoice->refreshTotal();

        return $invoice;
    }
}
