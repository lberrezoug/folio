<?php

namespace App\Filament\Resources\Contracts\RelationManagers;

use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Contracts\Tables\ContractsTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Contracts, amendments and NDAs of a company or a quote, read-only:
 * creation and actions go through the contracts resource.
 */
class ContractsRelationManager extends RelationManager
{
    protected static string $relationship = 'contracts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('contracts.relation_title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('contracts.model_label');
    }

    protected static ?string $relatedResource = ContractResource::class;

    public function table(Table $table): Table
    {
        return ContractsTable::configure($table);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
