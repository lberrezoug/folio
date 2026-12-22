<?php

namespace App\Models\Concerns;

use App\Models\ApiRemoval;
use App\Models\Company;

/**
 * Records of a company (contacts, contracts, missions, quotes, invoices): tells the API clients when one of
 * them disappears or leaves the shared companies.
 */
trait ReportsApiRemoval
{
    public static function bootReportsApiRemoval(): void
    {
        static::deleted(function (self $record): void {
            if ($record->isListedByApi() && self::apiCompany($record->getAttribute('company_id'))?->api_shared_at !== null) {
                ApiRemoval::record($record->apiType(), $record->getAttribute('public_id'), ApiRemoval::DELETED);
            }
        });

        static::updated(function (self $record): void {
            // Restored, or moved to a shared company.
            if (! $record->isListedByApi() || ! $record->wasChanged(['company_id', 'deleted_at']) || ($record->getAttributes()['deleted_at'] ?? null) !== null) {
                return;
            }

            if (self::apiCompany($record->getAttribute('company_id'))?->isSharedByApi()) {
                ApiRemoval::forget($record->apiType(), $record->getAttribute('public_id'));
            } elseif ($record->wasChanged('company_id')
                && self::apiCompany($record->getPrevious()['company_id'] ?? null)?->api_shared_at !== null) {
                ApiRemoval::record($record->apiType(), $record->getAttribute('public_id'), ApiRemoval::WITHDRAWN);
            }
        });
    }

    public function apiType(): string
    {
        return strtolower(class_basename($this));
    }

    /**
     * False for the records the API never lists.
     */
    protected function isListedByApi(): bool
    {
        return true;
    }

    private static function apiCompany(mixed $id): ?Company
    {
        return $id === null ? null : Company::query()->withTrashed()->find($id);
    }
}
