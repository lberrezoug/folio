<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Multi-page document rule not respected (unsuitable template, document not ready...).
 * The message, in French, is shown as is to the user.
 */
class DocumentException extends RuntimeException
{
    public static function quoteRequired(): self
    {
        return new self(__('errors.document.quote_required'));
    }

    public static function manualFieldsLeft(int $count): self
    {
        return new self(trans_choice('errors.document.manual_fields_left', $count, ['count' => $count]));
    }

    public static function quoteNotIssued(): self
    {
        return new self(__('errors.document.quote_not_issued'));
    }

    public static function missingPrice(): self
    {
        return new self(__('errors.document.missing_price'));
    }

    public static function fileMissing(): self
    {
        return new self(__('errors.document.file_missing'), 404);
    }

    public static function fileAltered(): self
    {
        return new self(__('errors.document.file_altered'), 409);
    }

    public static function notFinalized(): self
    {
        return new self(__('errors.document.not_finalized'));
    }

    public static function notLatestVersion(): self
    {
        return new self(__('errors.document.not_latest_version'));
    }

    public static function quoteChanged(): self
    {
        return new self(__('errors.document.quote_changed'));
    }

    public static function emailFieldsLeft(int $count): self
    {
        return new self(trans_choice('errors.document.email_fields_left', $count, ['count' => $count]));
    }

    public static function brochureRequired(): self
    {
        return new self(__('errors.document.brochure_required'));
    }
}
