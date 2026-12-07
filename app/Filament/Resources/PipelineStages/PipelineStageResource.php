<?php

namespace App\Filament\Resources\PipelineStages;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\PipelineStages\Pages\ManagePipelineStages;
use App\Models\PipelineStage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PipelineStageResource extends Resource
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use SentenceCaseLabels;

    protected static ?string $model = PipelineStage::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-columns';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('pipeline.stages.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pipeline.stages.plural_model_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('pipeline.stages.navigation_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label(__('pipeline.stages.fields.name'))->required()->maxLength(50),
                ColorPicker::make('color')->label(__('pipeline.stages.fields.color'))->hex()->required()->default('#94a3b8'),
                Toggle::make('is_won')->label(__('pipeline.stages.fields.is_won'))
                    ->helperText(__('pipeline.stages.helpers.is_won'))
                    ->disabled(fn (Get $get): bool => (bool) $get('is_lost')),
                Toggle::make('is_lost')->label(__('pipeline.stages.fields.is_lost'))
                    ->helperText(__('pipeline.stages.helpers.is_lost'))
                    ->disabled(fn (Get $get): bool => (bool) $get('is_won')),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('sort_order')->label(__('pipeline.stages.columns.order')),
                ColorColumn::make('color')->label(__('pipeline.stages.fields.color')),
                TextColumn::make('name')->label(__('pipeline.stages.fields.name')),
                IconColumn::make('is_won')->label(__('pipeline.stages.columns.won'))->boolean(),
                IconColumn::make('is_lost')->label(__('pipeline.stages.columns.lost'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePipelineStages::route('/'),
        ];
    }
}
