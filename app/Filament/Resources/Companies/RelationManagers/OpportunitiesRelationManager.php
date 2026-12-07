<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Resources\Opportunities\Schemas\OpportunityForm;
use App\Filament\Resources\Opportunities\Tables\OpportunitiesTable;
use App\Models\Company;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OpportunitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'opportunities';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('opportunities.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('opportunities.model_label');
    }

    public function form(Schema $schema): Schema
    {
        /** @var Company $company */
        $company = $this->getOwnerRecord();

        return OpportunityForm::configure($schema, company: $company);
    }

    public function table(Table $table): Table
    {
        return OpportunitiesTable::configure($table, withCompany: false)
            ->headerActions([
                CreateAction::make(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}
