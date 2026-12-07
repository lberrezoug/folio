<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Contract rule not respected (amendment without issued parent, unsuitable template...).
 * The message, in French, is shown as is to the user.
 */
class ContractException extends RuntimeException
{
    public static function addendumNeedsParent(): self
    {
        return new self(__('errors.contract.addendum_needs_parent'));
    }

    public static function parentNotUsable(string $parent): self
    {
        return new self(__('errors.contract.parent_not_usable', ['parent' => $parent]));
    }

    public static function parentOnlyForAddendum(): self
    {
        return new self(__('errors.contract.parent_only_for_addendum'));
    }

    public static function otherCompany(string $what): self
    {
        return new self(__('errors.contract.other_company', ['what' => $what]));
    }

    public static function documentMissing(): self
    {
        return new self(__('errors.contract.document_missing'));
    }

    public static function missingReason(): self
    {
        return new self(__('errors.contract.missing_reason'));
    }

    public static function futureSignature(): self
    {
        return new self(__('errors.contract.future_signature'));
    }
}
