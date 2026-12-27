<?php

namespace App\Filament\Resources\SalesDocuments\Schemas;

use App\Enums\ServiceUnit;
use App\Models\Company;
use App\Models\Contact;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\Service;
use App\Settings\DocumentSettings;
use App\Support\Locales;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Closure;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Form shared by quotes and proformas; its client block and its lines
 * are also used by invoices. Amounts stay strings until the
 * BigDecimal cast; the displayed totals are only a preview, the model
 * recalculates them on save.
 */
class SalesDocumentForm
{
    private const AMOUNT_RULES = ['numeric', 'decimal:0,2', 'gte:0', 'lt:1000000000000'];

    public static function configure(Schema $schema): Schema
    {
        $settings = app(DocumentSettings::class);

        return $schema
            ->columns(1)
            ->components([
                self::clientSection(),
                Section::make(__('sales.form.sections.lines'))
                    ->schema([
                        self::linesRepeater(),
                        self::totalPreview(__('sales.form.document_total')),
                    ]),
                Section::make(__('sales.form.sections.terms'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('validity_days')->label(__('sales.fields.validity'))
                            ->integer()->required()->minValue(1)->maxValue(365)
                            ->default($settings->quote_validity_days)
                            ->suffix(__('sales.form.days'))
                            ->helperText(__('sales.form.validity_helper')),
                        Textarea::make('payment_terms')->label(__('sales.fields.payment_terms'))
                            ->rows(4)->columnSpanFull()
                            ->default(SalesDocument::defaultPaymentTerms($settings)),
                    ]),
            ]);
    }

    /**
     * Company, contact and opportunity of the same company, subject.
     *
     * @param  list<Component>  $extra  fields added after the subject
     * @param  bool|Closure  $lockCompany  company not editable (and not saved)
     */
    public static function clientSection(array $extra = [], bool|Closure $lockCompany = false): Section
    {
        return Section::make(__('sales.form.sections.client'))
            ->columns(2)
            ->schema([
                Select::make('company_id')->label(__('sales.fields.company'))
                    ->relationship('company', 'legal_name')
                    ->searchable()->preload()->required()
                    ->disabled($lockCompany)
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('contact_id', null);
                        $set('opportunity_id', null);
                    }),
                Select::make('contact_id')->label(__('sales.fields.contact'))
                    ->relationship('contact', 'last_name', fn (Builder $query, Get $get) => $query->where('company_id', $get('company_id')))
                    ->getOptionLabelFromRecordUsing(fn (Contact $record): string => $record->full_name)
                    // Server-side check: the contact must belong to the chosen company.
                    ->rule(fn (Get $get) => Rule::exists('contacts', 'id')->where('company_id', $get('company_id')))
                    ->disabled(fn (Get $get): bool => blank($get('company_id'))),
                Select::make('opportunity_id')->label(__('sales.fields.opportunity'))
                    ->relationship('opportunity', 'title', fn (Builder $query, Get $get) => $query->where('company_id', $get('company_id')))
                    ->rule(fn (Get $get) => Rule::exists('opportunities', 'id')->where('company_id', $get('company_id')))
                    ->disabled(fn (Get $get): bool => blank($get('company_id'))),
                TextInput::make('subject')->label(__('sales.fields.subject'))->required()->maxLength(255),
                ...$extra,
            ]);
    }

    /**
     * Entered lines (optional catalog service, positive price).
     * `$modifyQueryUsing` restricts the lines managed by the form.
     */
    public static function linesRepeater(?Closure $modifyQueryUsing = null): Repeater
    {
        return Repeater::make('lines')->label(__('sales.fields.lines'))->hiddenLabel()
            ->relationship(modifyQueryUsing: $modifyQueryUsing)
            ->orderColumn('position')
            ->minItems(1)
            ->defaultItems(1)
            ->addActionLabel(__('sales.form.add_line'))
            ->columns(12)
            ->schema([
                Select::make('service_id')->label(__('sales.fields.service'))
                    ->options(fn (): array => Service::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (mixed $state, Set $set, Get $get) => self::fillFromService($state, $set, $get))
                    ->columnSpan(12),
                Textarea::make('description')->label(__('sales.fields.description'))->required()->rows(2)->autosize()->columnSpan(12),
                TextInput::make('quantity')->label(__('sales.fields.quantity'))
                    ->inputMode('decimal')->required()->default('1')
                    ->rules(['numeric', 'decimal:0,2', 'gt:0', 'lt:100000000'])
                    ->live(onBlur: true)
                    ->columnSpan(2),
                Select::make('unit')->label(__('sales.fields.unit'))->options(ServiceUnit::class)
                    ->required()->default(ServiceUnit::Flat->value)
                    ->columnSpan(3),
                TextInput::make('unit_price')->label(__('sales.fields.unit_price'))
                    ->inputMode('decimal')->required()->rules(self::AMOUNT_RULES)->suffix('DA')
                    ->live(onBlur: true)
                    ->columnSpan(4),
                Placeholder::make('line_total')->label(__('sales.fields.total'))
                    ->content(fn (Get $get): string => Money::format(self::lineTotal($get('quantity'), $get('unit_price'))))
                    ->columnSpan(3),
            ]);
    }

    public static function totalPreview(string $label): Placeholder
    {
        return Placeholder::make('document_total')->label($label)
            ->content(fn (Get $get): string => Money::format(self::documentTotal($get('lines'))));
    }

    private static function fillFromService(mixed $serviceId, Set $set, Get $get): void
    {
        $service = filled($serviceId) ? Service::query()->find($serviceId) : null;

        if ($service === null) {
            return;
        }

        // The line is written in the client's language (contact, then company).
        $contact = filled($get('../../contact_id')) ? Contact::query()->find($get('../../contact_id')) : null;
        $company = filled($get('../../company_id')) ? Company::query()->find($get('../../company_id')) : null;

        $set('description', $service->lineTextIn(Locales::forClient($contact?->locale, $company?->locale)));
        $set('unit', $service->unit);
        $set('unit_price', (string) $service->unit_price);
    }

    /**
     * Preview of a line's total; null while the input is not a valid amount.
     */
    private static function lineTotal(mixed $quantity, mixed $unitPrice): ?BigDecimal
    {
        $valid = fn (mixed $value): bool => is_string($value) && preg_match('/^\d{1,12}(\.\d{1,2})?$/', $value) === 1;

        return $valid($quantity) && $valid($unitPrice)
            ? SalesDocumentLine::computeTotal($quantity, $unitPrice)
            : null;
    }

    private static function documentTotal(mixed $lines): BigDecimal
    {
        return collect(is_array($lines) ? $lines : [])->reduce(
            fn (BigDecimal $sum, mixed $line): BigDecimal => $sum->plus(
                is_array($line) ? (self::lineTotal($line['quantity'] ?? null, $line['unit_price'] ?? null) ?? BigDecimal::zero()) : BigDecimal::zero(),
            ),
            BigDecimal::zero(),
        );
    }
}
