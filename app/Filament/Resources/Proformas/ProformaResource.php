<?php

namespace App\Filament\Resources\Proformas;

use App\Enums\SalesDocumentType;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Proformas\Pages\CreateProforma;
use App\Filament\Resources\Proformas\Pages\EditProforma;
use App\Filament\Resources\Proformas\Pages\ListProformas;
use App\Filament\Resources\Proformas\Pages\ViewProforma;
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

/**
 * Proforma invoices: no accounting value, outside the invoice numbering.
 */
class ProformaResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    public const TYPE = SalesDocumentType::Proforma;

    protected static ?string $model = SalesDocument::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-files';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'proformas';

    public static function getNavigationGroup(): ?string
    {
        return __('themes.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.proforma.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.proforma.plural');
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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', self::TYPE->value);
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof SalesDocument ? $record->label() : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProformas::route('/'),
            'create' => CreateProforma::route('/create'),
            'view' => ViewProforma::route('/{record}'),
            'edit' => EditProforma::route('/{record}/edit'),
        ];
    }
}
