<?php

namespace App\Actions\Missions;

use App\Enums\ChecklistPhase;
use App\Enums\ContractType;
use App\Enums\MissionStatus;
use App\Enums\ServiceUnit;
use App\Exceptions\MissionException;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Mission;
use App\Models\PreparedMission;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Settings\MissionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Creates a planned mission from a quote and/or a contract of the company.
 * The title comes from the quote (subject) or the contract; the daily rate, from the
 * first line at the quote date.
 */
final class CreateMission
{
    public function __construct(private readonly MissionSettings $settings) {}

    /**
     * @param  array<string, mixed>  $data  title, contact_id, starts_on, planned_end_on, daily_rate
     * @param  PreparedMission|null  $prepared  described through the API: gives its identifiers and tasks
     */
    public function handle(Company $company, array $data, ?SalesDocument $quote = null, ?Contract $contract = null, ?PreparedMission $prepared = null): Mission
    {
        if ($quote === null && $contract === null) {
            throw MissionException::needsQuoteOrContract();
        }

        if ($quote !== null && $quote->company_id !== $company->id) {
            throw MissionException::otherCompany(__('actions.subjects.quote'));
        }

        if ($contract !== null) {
            if ($contract->company_id !== $company->id) {
                throw MissionException::otherCompany(__('actions.subjects.contract'));
            }

            if ($contract->type === ContractType::Addendum) {
                throw MissionException::addendumNotAllowed();
            }

            if ($quote !== null && $contract->sales_document_id !== null && $contract->sales_document_id !== $quote->id) {
                throw MissionException::contractOfOtherQuote();
            }
        }

        $contactId = $data['contact_id'] ?? $quote?->contact_id;
        $contactId ??= $contract?->contact_id;

        if ($contactId !== null && Contact::query()->withTrashed()->find($contactId)?->company_id !== $company->id) {
            throw MissionException::otherCompany(__('actions.subjects.contact'));
        }

        $startsOn = filled($data['starts_on'] ?? null) ? CarbonImmutable::parse($data['starts_on']) : null;
        $plannedEnd = filled($data['planned_end_on'] ?? null) ? CarbonImmutable::parse($data['planned_end_on']) : null;

        if ($startsOn !== null && $plannedEnd !== null && $plannedEnd->isBefore($startsOn)) {
            throw MissionException::endBeforeStart();
        }

        $mission = new Mission([
            'company_id' => $company->id,
            'contact_id' => $contactId,
            'sales_document_id' => $quote?->id,
            'contract_id' => $contract?->id,
            'title' => filled($data['title'] ?? null) ? $data['title'] : ($quote->subject ?? $contract?->title),
            'starts_on' => $startsOn,
            'planned_end_on' => $plannedEnd,
            'daily_rate' => filled($data['daily_rate'] ?? null) ? $data['daily_rate'] : $this->dailyRate($quote),
        ]);
        $mission->status = MissionStatus::Planned;

        if ($prepared !== null) {
            $mission->forceFill(['public_id' => $prepared->public_id, 'api_token_name' => $prepared->api_token_name]);
        }

        return DB::transaction(function () use ($mission, $prepared): Mission {
            $mission->save();

            $lists = [
                ChecklistPhase::Launch->value => $this->settings->launch_checklist,
                ChecklistPhase::Closing->value => $this->settings->closing_checklist,
            ];

            foreach ($lists as $phase => $labels) {
                foreach ($labels as $position => $label) {
                    $mission->checklistItems()->create(['phase' => $phase, 'position' => $position, 'label' => $label]);
                }
            }

            foreach ($prepared->tasks ?? [] as $position => $task) {
                $mission->tasks()->make(['title' => $task['title'], 'position' => $position])
                    ->forceFill(['public_id' => $task['id'], 'api_token_name' => $task['token'] ?? $prepared->api_token_name])->save();
            }

            return $mission->load('checklistItems');
        });
    }

    private function dailyRate(?SalesDocument $quote): ?string
    {
        $line = $quote?->lines->first(fn (SalesDocumentLine $line): bool => $line->unit === ServiceUnit::Day);

        return $line?->unit_price === null ? null : (string) $line->unit_price;
    }
}
