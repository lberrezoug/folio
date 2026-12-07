<?php

namespace App\Filament\Resources\Templates\Schemas;

use App\Enums\TemplateType;
use App\Filament\Support\BlockBuilder;
use App\Models\Template;
use App\Support\Activities\ActivityCatalog;
use App\Support\Locales;
use App\Templates\VariableCatalog;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Unique;

class TemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('key')->label(__('templates.fields.key'))
                    ->required()
                    ->maxLength(100)
                    ->regex('/^[a-z0-9-]+$/')
                    ->validationMessages(['regex' => __('templates.form.key_regex')])
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('locale', (string) $get('locale')))
                    ->live(onBlur: true)
                    ->disabled(fn (?Template $record): bool => $record !== null)
                    ->dehydrated(fn (?Template $record): bool => $record === null)
                    ->helperText(__('templates.form.key_helper')),
                Select::make('type')->label(__('templates.fields.type'))
                    ->options(TemplateType::class)
                    ->required()
                    ->live()
                    ->disabled(fn (?Template $record): bool => $record !== null)
                    ->dehydrated(fn (?Template $record): bool => $record === null),
                Select::make('locale')->label(__('templates.fields.locale'))
                    ->options(fn (): array => Locales::options())
                    ->in(Locales::codes())
                    ->default(fn (): string => Locales::forClient())
                    ->required()
                    ->disabled(fn (?Template $record): bool => $record !== null)
                    ->dehydrated(fn (?Template $record): bool => $record === null)
                    ->helperText(__('templates.form.locale_helper')),
                Select::make('activity')->label(__('templates.fields.activity'))
                    ->getSearchResultsUsing(fn (?string $search): array => ActivityCatalog::scopeOptions($search))
                    ->getOptionLabelUsing(fn (?string $value): ?string => ActivityCatalog::scopeLabel($value))
                    ->options(fn (): array => ActivityCatalog::scopeOptions())
                    ->in(fn (): array => ActivityCatalog::templateCodes())
                    ->searchable()
                    ->placeholder(__('templates.form.activity_all'))
                    ->helperText(__('templates.form.activity_helper')),
                TextInput::make('name')->label(__('templates.fields.name'))->required()->maxLength(255)->columnSpanFull(),
                Grid::make(['default' => 1, 'lg' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Group::make([
                            Actions::make([
                                Action::make('insertVariable')
                                    ->label(__('templates.form.insert_variable'))
                                    ->icon(Heroicon::OutlinedVariable)
                                    ->color('gray')
                                    ->alpineClickHandler("\$dispatch('open-variable-picker')"),
                            ])->extraAttributes(['class' => 'fvp-mobile-only']),
                            TextInput::make('subject')->label(__('templates.fields.subject'))
                                ->maxLength(255)
                                ->visible(fn (Get $get): bool => self::typeOf($get('type')) === TemplateType::Email),
                            RichEditor::make('body')->label(__('templates.fields.body'))
                                ->required()
                                ->visible(fn (Get $get): bool => self::typeOf($get('type')) !== TemplateType::Brochure),
                            BlockBuilder::make()
                                ->visible(fn (Get $get): bool => self::typeOf($get('type')) === TemplateType::Brochure),
                        ])->columnSpan(['lg' => 2]),
                        View::make('filament.templates.variables')
                            ->columnSpan(['lg' => 1])
                            ->viewData(fn (Get $get): array => self::pickerData(
                                self::typeOf($get('type')),
                                is_string($get('key')) ? $get('key') : null,
                            )),
                    ]),
                Toggle::make('is_active')->label(__('templates.fields.is_active'))->default(true),
                View::make('filament.templates.preview')
                    ->columnSpanFull()
                    ->viewData(fn ($livewire): array => [
                        'html' => data_get($livewire, 'previewHtml'),
                        'subject' => data_get($livewire, 'previewSubject'),
                    ]),
            ]);
    }

    /** A Select fed by an enum returns the instance or the value depending on the moment. */
    private static function typeOf(mixed $state): ?TemplateType
    {
        return $state instanceof TemplateType ? $state : (is_string($state) ? TemplateType::tryFrom($state) : null);
    }

    /**
     * Variable picker data: all catalog categories,
     * and those relevant to this template (the rest is behind
     * "All variables").
     *
     * @return array{groups: list<array{id: string, label: string, items: list<array{key: string, label: string, example: string, snippet: string}>}>, relevant: list<string>}
     */
    public static function pickerData(?TemplateType $type, ?string $key): array
    {
        $labels = VariableCatalog::groupLabels();
        $groups = [];

        foreach (VariableCatalog::groups() as $group => $variables) {
            $items = [];

            foreach ($variables as $name => $variable) {
                $items[] = [
                    'key' => $name,
                    'label' => $variable['label'],
                    'example' => $variable['example'],
                    'snippet' => VariableCatalog::snippet($group, $name),
                ];
            }

            $groups[] = ['id' => $group, 'label' => $labels[$group] ?? ucfirst($group), 'items' => $items];
        }

        return ['groups' => $groups, 'relevant' => VariableCatalog::categoriesFor($type, $key)];
    }
}
