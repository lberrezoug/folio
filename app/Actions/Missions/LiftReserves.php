<?php

namespace App\Actions\Missions;

use App\Enums\AcceptanceDecision;
use App\Exceptions\MissionException;
use App\Models\AcceptanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lifting the reservations of a signed acceptance report: the only change allowed after signing.
 */
final class LiftReserves
{
    public function handle(AcceptanceReport $report, CarbonImmutable $liftedOn): AcceptanceReport
    {
        if ($liftedOn->isAfter(CarbonImmutable::today())) {
            throw MissionException::futureDate(__('actions.dates.lift'));
        }

        return DB::transaction(function () use ($report, $liftedOn): AcceptanceReport {
            $current = AcceptanceReport::query()->lockForUpdate()->findOrFail($report->id);

            if (! $current->isSigned() || $current->decision !== AcceptanceDecision::AcceptedWithReserves || $current->reserves_lifted_on !== null) {
                throw MissionException::noReservesToLift();
            }

            $current->forceFill(['reserves_lifted_on' => $liftedOn])->save();
            $report->setRawAttributes($current->getAttributes(), sync: true);

            return $report;
        });
    }
}
