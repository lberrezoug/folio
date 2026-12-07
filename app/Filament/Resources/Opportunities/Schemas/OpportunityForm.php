<?php

namespace App\Filament\Resources\Opportunities\Schemas;

use App\Models\Company;
use App\Models\Contact;
use App\Models\PipelineStage;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * The amount stays a string until the BigDecimal cast (no numeric() field).
 */
class OpportunityForm
{
    /**
     * @param  Company|null  $company  imposed company (company page).
     */
    public static function configure(Schema $schema, ?Company $company = null): Schema
    {
        $companyId = fn (Get $get): mixed => $company?->getKey() ?? $get('company_id');

        return $schema
            ->components([
                Section::make(__('opportunities.sections.opportunity'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')->label(__('opportunities.fields.title'))->required()->maxLength(255)->columnSpanFull(),
                        Select::make('company_id')->label(__('opportunities.fields.company'))
                            ->relationship('company', 'legal_name')
                            ->searchable()->preload()->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('contact_id', null))
                            ->visible($company === null),
                        Select::make('contact_id')->label(__('opportunities.fields.contact'))
                            ->relationship(
                                'contact',
                                'last_name',
                                fn (Builder $query, Get $get) => $query->where('company_id', $companyId($get)),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Contact $record): string => $record->full_name)
                            // Server-side check: the contact must belong to the chosen company.
                            ->rule(fn (Get $get) => Rule::exists('contacts', 'id')->where('company_id', $companyId($get)))
                            ->disabled(fn (Get $get): bool => blank($companyId($get))),
                        Select::make('pipeline_stage_id')->label(__('opportunities.fields.stage'))
                            ->relationship('stage', 'name', fn (Builder $query) => $query->orderBy('sort_order'))
                            ->default(fn (): ?int => PipelineStage::query()->ordered()->value('id'))
                            ->required(),
                        TextInput::make('estimated_amount')->label(__('opportunities.fields.estimated_amount'))
                            ->inputMode('decimal')->rules(['nullable', 'numeric', 'decimal:0,2', 'gte:0', 'lt:1000000000000'])
                            ->suffix('DA'),
                        TextInput::make('probability')->label(__('opportunities.fields.probability'))
                            ->integer()->required()->minValue(0)->maxValue(100)->default(10)->suffix('%'),
                    ]),
                Section::make(__('opportunities.sections.next_action'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('next_action')->label(__('opportunities.fields.next_action'))->maxLength(255),
                        DatePicker::make('next_action_date')->label(__('opportunities.fields.next_action_date'))
                            ->requiredWith('next_action'),
                    ]),
            ]);
    }
}
