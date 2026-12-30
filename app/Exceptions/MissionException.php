<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Mission rule not respected. The message, in French, is shown as is
 * to the user.
 */
class MissionException extends RuntimeException
{
    public static function needsQuoteOrContract(): self
    {
        return new self(__('errors.mission.needs_quote_or_contract'));
    }

    public static function otherCompany(string $what): self
    {
        return new self(__('errors.mission.other_company', ['what' => $what]));
    }

    public static function addendumNotAllowed(): self
    {
        return new self(__('errors.mission.addendum_not_allowed'));
    }

    public static function contractOfOtherQuote(): self
    {
        return new self(__('errors.mission.contract_of_other_quote'));
    }

    /**
     * @param  list<string>  $blockers  see Mission::deletionBlockers()
     */
    public static function notDeletable(array $blockers): self
    {
        return new self(__('missions.delete.impossible', [
            'what' => implode(', ', array_map(fn (string $blocker): string => __('missions.delete.blockers.'.$blocker), $blockers)),
        ]));
    }

    public static function endBeforeStart(): self
    {
        return new self(__('errors.mission.end_before_start'));
    }

    public static function emptyTimeSheet(string $month): self
    {
        return new self(__('errors.mission.empty_time_sheet', ['month' => $month]));
    }

    public static function timeSheetNotValidated(): self
    {
        return new self(__('errors.mission.time_sheet_not_validated'));
    }

    public static function zeroQuantity(string $month): self
    {
        return new self(__('errors.mission.zero_quantity', ['month' => $month]));
    }

    public static function noDailyRate(): self
    {
        return new self(__('errors.mission.no_daily_rate'));
    }

    public static function timeSheetInvoiced(string $month): self
    {
        return new self(__('errors.mission.time_sheet_invoiced', ['month' => $month]));
    }

    public static function scanNotAllowed(): self
    {
        return new self(__('errors.mission.scan_not_allowed'));
    }

    public static function emptySheet(): self
    {
        return new self(__('errors.mission.sheet_empty'));
    }

    public static function futureDate(string $what): self
    {
        return new self(__('errors.mission.future_date', ['what' => $what]));
    }

    public static function missingReserves(): self
    {
        return new self(__('errors.mission.missing_reserves'));
    }

    public static function missingRefusalReason(): self
    {
        return new self(__('errors.mission.missing_refusal_reason'));
    }

    public static function noReservesToLift(): self
    {
        return new self(__('errors.mission.no_reserves_to_lift'));
    }

    public static function balanceNotDue(): self
    {
        return new self(__('errors.mission.balance_not_due'));
    }

    public static function noAcceptedQuote(): self
    {
        return new self(__('errors.mission.no_accepted_quote'));
    }

    public static function noRecipient(): self
    {
        return new self(__('errors.mission.no_recipient'));
    }
}
