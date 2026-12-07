<?php

namespace App\Filament\Resources\Documents;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Documents\Pages\EditDocument;
use App\Filament\Resources\Documents\Pages\ListDocuments;
use App\Filament\Resources\Documents\Pages\ViewDocument;
use App\Filament\Resources\Documents\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\Documents\Schemas\DocumentForm;
use App\Filament\Resources\Documents\Schemas\DocumentInfolist;
use App\Filament\Resources\Documents\Tables\DocumentsTable;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Document;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Multi-page documents (commercial proposals). A document originates from a quote, through
 * the "Generate the proposal" action: there is no direct creation here.
 */
class DocumentResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = Document::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-doc';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'documents';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.missions');
    }

    public static function getNavigationLabel(): string
    {
        return __('documents.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('documents.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('documents.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return DocumentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DocumentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DocumentsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Document ? $record->title : null;
    }

    public static function getRelations(): array
    {
        return [
            VersionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocuments::route('/'),
            'view' => ViewDocument::route('/{record}'),
            'edit' => EditDocument::route('/{record}/edit'),
        ];
    }
}
