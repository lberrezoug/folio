<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Invoice;
use App\Settings\ComplianceSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Run every night by the scheduler (law 18-07): a prospect - non-anonymized contact
 * whose company has no issued invoice - with no interaction since
 * the configured duration (or, failing that, since creation) is flagged "to
 * anonymize". The flag disappears if they get back in touch or become a client.
 * Nothing is anonymized automatically.
 *
 * The flag is a technical indicator: it is written through the query
 * builder, without touching updated_at or the activity log.
 */
class FlagDormantProspects extends Command
{
    protected $signature = 'folio:flag-dormant-prospects';

    protected $description = 'Flag prospects with no interaction within the retention period';

    public function handle(ComplianceSettings $settings): int
    {
        $threshold = CarbonImmutable::now()->subMonths($settings->prospect_retention_months);
        $flagged = 0;
        $cleared = 0;

        // Client companies: at least one issued invoice (a draft does not count).
        $clientCompanyIds = array_flip(Invoice::query()->whereNotNull('number')->distinct()->pluck('company_id')->all());

        Contact::withTrashed()
            ->select(['id', 'company_id', 'created_at', 'anonymized_at', 'retention_flagged_at'])
            ->withMax('interactions', 'occurred_at')
            ->eachById(function (Contact $contact) use ($threshold, $clientCompanyIds, &$flagged, &$cleared): void {
                $lastActivity = $contact->getAttribute('interactions_max_occurred_at') ?? $contact->created_at;
                $dormant = ! $contact->isAnonymized()
                    && ! isset($clientCompanyIds[$contact->company_id])
                    && $lastActivity !== null
                    && CarbonImmutable::parse($lastActivity)->lessThan($threshold);

                if ($dormant && $contact->retention_flagged_at === null) {
                    $this->setFlag($contact, CarbonImmutable::now());
                    $flagged++;
                } elseif (! $dormant && $contact->retention_flagged_at !== null) {
                    $this->setFlag($contact, null);
                    $cleared++;
                }
            });

        $this->info(__('console.flag_dormant_prospects.summary', ['flagged' => $flagged, 'cleared' => $cleared]));

        return self::SUCCESS;
    }

    private function setFlag(Contact $contact, ?CarbonImmutable $value): void
    {
        Contact::withTrashed()->whereKey($contact->id)->toBase()->update([
            'retention_flagged_at' => $value?->toDateTimeString(),
        ]);
    }
}
