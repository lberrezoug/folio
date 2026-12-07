<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\Companies\RelationManagers\InteractionsRelationManager;
use App\Filament\Resources\Companies\RelationManagers\OpportunitiesRelationManager;
use App\Filament\Resources\Companies\Schemas\CompanyForm;
use App\Filament\Resources\Companies\Schemas\CompanyInfolist;
use App\Filament\Resources\Companies\Tables\CompaniesTable;
use App\Filament\Resources\Contracts\RelationManagers\ContractsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\MissionsRelationManager;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Company;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class CompanyResource extends Resource
{
    use HidesNavigationIconInGlass;

    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-building';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'legal_name';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.prospecting');
    }

    public static function getModelLabel(): string
    {
        return __('companies.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('companies.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return CompanyForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CompanyInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompaniesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ContactsRelationManager::class,
            OpportunitiesRelationManager::class,
            InteractionsRelationManager::class,
            ContractsRelationManager::class,
            MissionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
