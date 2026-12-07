<?php

namespace App\Actions\Missions;

use App\Enums\AcceptanceDecision;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\AcceptanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Filing of the signed acceptance report (scan already on the private disk) with the customer's decision.
 * After signing, the report is frozen; the interface offers the balance invoice if
 * CreateMissionBalanceInvoice::proposes() allows it.
 */
final class SignAcceptanceReport
{
    /**
     * @param  array<string, mixed>  $data  decision, signed_on, reserves, reserves_due_on, refusal_reason
     */
    public function handle(AcceptanceReport $report, array $data, string $path): AcceptanceReport
    {
        $decision = $data['decision'] instanceof AcceptanceDecision
            ? $data['decision']
            : AcceptanceDecision::from((string) $data['decision']);
        $signedOn = CarbonImmutable::parse($data['signed_on']);

        if ($signedOn->isAfter(CarbonImmutable::today())) {
            throw MissionException::futureDate(__('actions.dates.signature'));
        }

        if ($decision === AcceptanceDecision::AcceptedWithReserves && (blank($data['reserves'] ?? null) || blank($data['reserves_due_on'] ?? null))) {
            throw MissionException::missingReserves();
        }

        if ($decision === AcceptanceDecision::Refused && blank($data['refusal_reason'] ?? null)) {
            throw MissionException::missingRefusalReason();
        }

        return DB::transaction(function () use ($report, $decision, $signedOn, $data, $path): AcceptanceReport {
            $current = AcceptanceReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($current->isSigned()) {
                throw LockedDocumentException::locked(__('actions.subjects.signed_report'));
            }

            $withReserves = $decision === AcceptanceDecision::AcceptedWithReserves;

            $current->forceFill([
                'decision' => $decision,
                'signed_on' => $signedOn,
                'signed_file_path' => $path,
                'reserves' => $withReserves ? $data['reserves'] : null,
                'reserves_due_on' => $withReserves ? $data['reserves_due_on'] : null,
                'refusal_reason' => $decision === AcceptanceDecision::Refused ? $data['refusal_reason'] : null,
            ])->save();

            $report->setRawAttributes($current->getAttributes(), sync: true);

            return $report;
        });
    }
}
