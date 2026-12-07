<?php

namespace App\Filament\Resources\Documents\Schemas;

use App\Enums\TemplateType;
use App\Filament\Resources\Templates\Schemas\TemplateForm;
use App\Filament\Support\BlockBuilder;
use App\Filament\Support\DocumentPreview;
use App\Models\Document;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class DocumentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('title')->label(__('documents.fields.title'))
                    ->helperText(__('documents.form.title_helper'))
                    ->required()->maxLength(255),
                Grid::make(['default' => 1, 'lg' => 4])
                    ->schema([
                        Group::make([
                            Actions::make([
                                Action::make('insertVariable')
                                    ->label(__('documents.form.insert_variable'))
                                    ->icon(Heroicon::OutlinedVariable)
                                    ->color('gray')
                                    ->alpineClickHandler("\$dispatch('open-variable-picker')"),
                            ])->extraAttributes(['class' => 'fvp-mobile-only']),
                            BlockBuilder::make(),
                        ])->columnSpan(['lg' => 2]),
                        Tabs::make(__('documents.form.help_tabs'))
                            ->columnSpan(['lg' => 2])
                            ->contained(false)
                            ->tabs([
                                Tab::make(__('documents.form.preview_tab'))->icon(Heroicon::OutlinedEye)->schema([
                                    View::make('filament.documents.preview')
                                        ->viewData(fn (?Document $record): array => DocumentPreview::data($record, autosave: true)),
                                ]),
                                // Same variable picker as for templates.
                                Tab::make(__('documents.form.variables_tab'))->icon(Heroicon::OutlinedVariable)->schema([
                                    View::make('filament.templates.variables')
                                        ->viewData(fn (): array => TemplateForm::pickerData(TemplateType::Brochure, 'proposition-commerciale')),
                                ]),
                            ]),
                    ]),
            ]);
    }
}
