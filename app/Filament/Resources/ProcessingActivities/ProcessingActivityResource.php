<?php

namespace App\Filament\Resources\ProcessingActivities;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\ProcessingActivities\Pages\ManageProcessingActivities;
use App\Models\ProcessingActivity;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

/**
 * Register of processing activities (law 18-07), reserved to the owner (policy).
 */
class ProcessingActivityResource extends Resource
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use SentenceCaseLabels;

    protected static ?string $model = ProcessingActivity::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-shield';

    protected static ?int $navigationSort = 90;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('compliance.processing.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('compliance.processing.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('compliance.processing.navigation');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label(__('compliance.processing.name'))->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('purpose')->label(__('compliance.processing.purpose'))->required()->rows(2)->maxLength(2000)->columnSpanFull(),
                TextInput::make('legal_basis')->label(__('compliance.processing.legal_basis'))->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('data_subjects')->label(__('compliance.processing.data_subjects'))->required()->rows(2)->maxLength(2000),
                Textarea::make('data_categories')->label(__('compliance.processing.data_categories'))->required()->rows(2)->maxLength(2000),
                Textarea::make('recipients')->label(__('compliance.processing.recipients'))->required()->rows(2)->maxLength(2000),
                Textarea::make('retention')->label(__('compliance.processing.retention'))->required()->rows(2)->maxLength(2000),
                Textarea::make('security_measures')->label(__('compliance.processing.security_measures'))->rows(2)->maxLength(2000),
                Textarea::make('transfers')->label(__('compliance.processing.transfers'))->rows(2)->maxLength(2000),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->label(__('compliance.processing.name'))->searchable()->sortable()->wrap(),
                TextColumn::make('legal_basis')->label(__('compliance.processing.legal_basis'))->wrap(),
                TextColumn::make('retention')->label(__('compliance.processing.retention_short'))->limit(80)->wrap(),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProcessingActivities::route('/'),
        ];
    }
}
