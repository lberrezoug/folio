<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\SalesDocument;
use Filament\Forms\Components\BaseFileUpload;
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
 * Creation: type, client and, for an amendment, the parent contract, plus the document the
 * owner wrote (PDF, it can be attached later). Editing a draft: title, dates, amount and
 * document; the rest is fixed at creation.
 */
class ContractForm
{
    /**
     * The type selector provides the enum or its value depending on the moment (hydration
     * or test): accept both.
     */
    private static function isAddendum(Get $get): bool
    {
        $type = $get('type');

        return ($type instanceof ContractType ? $type : ContractType::tryFrom((string) $type)) === ContractType::Addendum;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('contracts.sections.contract'))
                    ->columns(2)
                    ->schema([
                        Select::make('type')->label(__('contracts.fields.type'))
                            ->options(ContractType::class)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('parent_id', null))
                            ->visibleOn('create'),
                        Select::make('company_id')->label(__('contracts.fields.company'))
                            ->relationship('company', 'legal_name')
                            ->searchable()->preload()->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('contact_id', null);
                                $set('sales_document_id', null);
                                $set('parent_id', null);
                            })
                            ->visibleOn('create'),
                        Select::make('contact_id')->label(__('contracts.fields.contact'))
                            ->relationship('contact', 'last_name', fn (Builder $query, Get $get) => $query->where('company_id', $get('company_id')))
                            ->getOptionLabelFromRecordUsing(fn (Contact $record): string => $record->full_name)
                            // Server-side check: the contact must belong to the chosen company.
                            ->rule(fn (Get $get) => Rule::exists('contacts', 'id')->where('company_id', $get('company_id')))
                            ->disabled(fn (Get $get): bool => blank($get('company_id')))
                            ->visibleOn('create'),
                        Select::make('sales_document_id')->label(__('contracts.fields.linked_quote'))
                            ->options(fn (Get $get): array => SalesDocument::query()
                                ->where('company_id', $get('company_id'))
                                ->whereNotNull('number')
                                ->orderByDesc('id')
                                ->pluck('number', 'id')
                                ->all())
                            ->disabled(fn (Get $get): bool => blank($get('company_id')))
                            ->helperText(__('contracts.form.quote_helper'))
                            ->visibleOn('create'),
                        Select::make('parent_id')->label(__('contracts.fields.parent'))
                            ->options(fn (Get $get): array => Contract::query()
                                ->where('company_id', $get('company_id'))
                                ->whereIn('status', [ContractStatus::Issued->value, ContractStatus::Signed->value])
                                ->where('type', '!=', ContractType::Addendum->value)
                                ->orderByDesc('id')
                                ->pluck('number', 'id')
                                ->all())
                            ->required(fn (Get $get): bool => self::isAddendum($get))
                            ->visible(fn (Get $get): bool => self::isAddendum($get))
                            ->helperText(__('contracts.form.parent_helper')),
                        TextInput::make('title')->label(__('contracts.fields.title'))
                            ->required(fn (string $operation): bool => $operation === 'edit')
                            ->maxLength(255)
                            ->helperText(fn (string $operation): ?string => $operation === 'create' ? __('contracts.form.title_helper') : null)
                            ->columnSpanFull(),
                        DatePicker::make('starts_on')->label(__('contracts.fields.start_date')),
                        DatePicker::make('ends_on')->label(__('contracts.fields.end_date'))->afterOrEqual('starts_on'),
                        TextInput::make('amount')->label(__('contracts.fields.amount'))
                            ->inputMode('decimal')
                            ->rules(['nullable', 'numeric', 'decimal:0,2', 'gte:0', 'lt:1000000000000'])
                            ->suffix('DA'),
                    ]),
                Section::make(__('contracts.sections.document'))
                    ->description(__('contracts.form.document_helper'))
                    ->schema([
                        PrivateDocumentUpload::make('file_path', 'contracts', fn (BaseFileUpload $upload): ?string => ($record = $upload->getRecord()) instanceof Contract ? $record->file_path : null)->hiddenLabel(),
                    ]),
            ]);
    }
}
