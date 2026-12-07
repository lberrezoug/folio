<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Meeting minutes operation refused. The message is shown as is to the user.
 */
class MeetingMinutesException extends RuntimeException
{
    public static function noRecipient(): self
    {
        return new self(__('errors.minutes.no_recipient'));
    }

    public static function noMinutes(): self
    {
        return new self(__('errors.minutes.no_minutes'));
    }
}
