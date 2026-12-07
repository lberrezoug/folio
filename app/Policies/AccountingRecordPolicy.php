<?php

namespace App\Policies;

use App\Enums\Area;

/**
 * Accounting records (invoices, credit notes, payments): viewed by the roles that have access to the
 * accounting area, written by the owner and by users carrying the invoicing box (see User::access).
 */
abstract class AccountingRecordPolicy extends AreaPolicy
{
    protected function area(): Area
    {
        return Area::Accounting;
    }
}
