<?php

namespace App\Filament\Resources\Missions\Schemas;

use App\Enums\ContractType;
use App\Enums\MissionStatus;
use App\Enums\SalesDocumentType;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\SalesDocument;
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
 * A mission is attached to a quote and/or a contract of the same company
 * (checked by CreateMission). The company, quote and contract can no
 * longer be changed after creation.
 */
class MissionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('missions.sections.mission'))
                    ->columns(2)
                    ->schema([
                        Select::make('company_id')->label(__('missions.fields.company'))
                            ->relationship('company', 'legal_name')
                            ->searchable()->preload()->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('contact_id', null);
                                $set('sales_document_id', null);
                                $set('contract_id', null);
                            })
                            ->visibleOn('create'),
                        Select::make('contact_id')->label(__('missions.fields.contact'))
                            ->relationship('contact', 'last_name', fn (Builder $query, Get $get) => $query->where('company_id', $get('company_id')))
                            ->getOptionLabelFromRecordUsing(fn (Contact $record): string => $record->full_name)
                            // Server-side check: the contact must belong to the chosen company.
                            ->rule(fn (Get $get) => Rule::exists('contacts', 'id')->where('company_id', $get('company_id')))
                            ->disabled(fn (Get $get): bool => blank($get('company_id')))
                            ->visibleOn('create'),
                        Select::make('sales_document_id')->label(__('missions.fields.quote'))
                            ->options(fn (Get $get): array => SalesDocument::query()
                                ->where('company_id', $get('company_id'))
                                ->where('type', SalesDocumentType::Quote->value)
                                ->latest('id')
                                ->get()
                                ->mapWithKeys(fn (SalesDocument $document): array => [$document->id => ($document->number ?? __('missions.form.draft_quote')).' — '.$document->subject])
                                ->all())
                            ->disabled(fn (Get $get): bool => blank($get('company_id')))
                            ->visibleOn('create'),
                        Select::make('contract_id')->label(__('missions.fields.contract'))
                            ->options(fn (Get $get): array => Contract::query()
                                ->where('company_id', $get('company_id'))
                                ->where('type', '!=', ContractType::Addendum->value)
                                ->latest('id')
                                ->get()
                                ->mapWithKeys(fn (Contract $contract): array => [$contract->id => ($contract->number ?? __('missions.form.draft_contract')).' — '.$contract->title])
                                ->all())
                            ->disabled(fn (Get $get): bool => blank($get('company_id')))
                            ->visibleOn('create'),
                        TextInput::make('title')->label(__('missions.fields.title'))
                            ->maxLength(255)
                            ->required(fn (string $operation): bool => $operation === 'edit')
                            ->helperText(fn (string $operation): ?string => $operation === 'create' ? __('missions.form.title_helper') : null)
                            ->columnSpanFull(),
                        Select::make('status')->label(__('missions.fields.status'))
                            ->options(MissionStatus::class)
                            ->required()
                            ->visibleOn('edit'),
                        DatePicker::make('starts_on')->label(__('missions.fields.starts_on')),
                        DatePicker::make('planned_end_on')->label(__('missions.fields.planned_end_on'))->afterOrEqual('starts_on'),
                        DatePicker::make('ended_on')->label(__('missions.fields.ended_on'))->visibleOn('edit'),
                        TextInput::make('daily_rate')->label(__('missions.fields.daily_rate'))
                            ->inputMode('decimal')
                            ->rules(['nullable', 'numeric', 'decimal:0,2', 'gt:0'])
                            ->suffix('DA')
                            ->helperText(__('missions.form.daily_rate_helper')),
                    ]),
            ]);
    }
}
