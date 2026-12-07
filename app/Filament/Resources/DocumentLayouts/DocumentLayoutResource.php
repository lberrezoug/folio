<?php

namespace App\Filament\Resources\DocumentLayouts;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\DocumentLayouts\Pages\CreateDocumentLayout;
use App\Filament\Resources\DocumentLayouts\Pages\EditDocumentLayout;
use App\Filament\Resources\DocumentLayouts\Pages\ListDocumentLayouts;
use App\Models\DocumentLayout;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class DocumentLayoutResource extends Resource
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use SentenceCaseLabels;

    protected static ?string $model = DocumentLayout::class;

    protected static ?string $slug = 'modeles-documents';

    protected static string|BackedEnum|null $navigationIcon = 'folio-layers';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('layouts.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('layouts.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('layouts.navigation_label');
    }

    public static function form(Schema $schema): Schema
    {
        return DocumentLayoutForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DocumentLayoutTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentLayouts::route('/'),
            'create' => CreateDocumentLayout::route('/create'),
            'edit' => EditDocumentLayout::route('/{record}/edit'),
        ];
    }
}
