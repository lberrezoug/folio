<?php

namespace App\Filament\Resources\Quotes;

use App\Enums\SalesDocumentType;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Contracts\RelationManagers\ContractsRelationManager;
use App\Filament\Resources\Missions\RelationManagers\MissionsRelationManager;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Filament\Resources\Quotes\Pages\ViewQuote;
use App\Filament\Resources\SalesDocuments\Schemas\SalesDocumentForm;
use App\Filament\Resources\SalesDocuments\Schemas\SalesDocumentInfolist;
use App\Filament\Resources\SalesDocuments\Tables\SalesDocumentsTable;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\SalesDocument;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class QuoteResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    public const TYPE = SalesDocumentType::Quote;

    protected static ?string $model = SalesDocument::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-file';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'devis';

    public static function getNavigationGroup(): ?string
    {
        return __('themes.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.quote.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.quote.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return SalesDocumentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SalesDocumentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesDocumentsTable::configure($table);
    }

    /**
     * Proformas share the table: they never appear here.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', self::TYPE->value);
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof SalesDocument ? $record->label() : null;
    }

    public static function getRelations(): array
    {
        return [
            ContractsRelationManager::class,
            MissionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotes::route('/'),
            'create' => CreateQuote::route('/create'),
            'view' => ViewQuote::route('/{record}'),
            'edit' => EditQuote::route('/{record}/edit'),
        ];
    }
}
