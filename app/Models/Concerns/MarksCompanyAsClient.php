<?php

namespace App\Models\Concerns;

use App\Models\Company;

/**
 * Records whose existence or state makes their company a client (API sharing, "automatic").
 * The model says when in makesClient().
 */
trait MarksCompanyAsClient
{
    public static function bootMarksCompanyAsClient(): void
    {
        static::saved(function (self $record): void {
            if ($record->makesClient()) {
                Company::query()->withTrashed()->whereNull('client_since')
                    ->find($record->getAttribute('company_id'))?->markAsClient();
            }
        });
    }
}
