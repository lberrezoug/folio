<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Enums\InvoiceType;
use App\Filament\Resources\SalesDocuments\Schemas\SalesDocumentForm;
use App\Models\Invoice;
use App\Settings\DocumentSettings;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * Invoice draft. Deposit and balance invoices originate from an accepted
 * quote: only the "simple" and "time-and-materials" types are created here. Deposit
 * deduction lines stay outside the form (recalculated at issue).
 */
class InvoiceForm
{
    /** @var list<InvoiceType> */
    private const MANUAL_TYPES = [InvoiceType::Standard, InvoiceType::TimeAndMaterials];

    public static function configure(Schema $schema): Schema
    {
        $settings = app(DocumentSettings::class);
        $manualTypes = array_map(fn (InvoiceType $type): string => $type->value, self::MANUAL_TYPES);

        return $schema
            ->columns(1)
            ->components([
                SalesDocumentForm::clientSection([
                    Select::make('type')->label(__('invoices.fields.invoice_type'))
                        ->options(collect(self::MANUAL_TYPES)->mapWithKeys(fn (InvoiceType $type): array => [$type->value => $type->getLabel()])->all())
                        ->in($manualTypes)
                        ->required()->default(InvoiceType::Standard->value)
                        ->visibleOn('create'),
                ], lockCompany: fn (?Invoice $record): bool => $record?->quote_id !== null),
                Section::make(__('sales.form.sections.lines'))
                    ->schema([
                        SalesDocumentForm::linesRepeater(fn (Builder $query) => $query->whereNull('deducted_invoice_id')),
                        SalesDocumentForm::totalPreview(__('invoices.fields.lines_total'))
                            ->helperText(__('invoices.fields.lines_total_helper')),
                    ]),
                Section::make(__('sales.form.sections.terms'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('payment_term_days')->label(__('invoices.fields.payment_term_days'))
                            ->integer()->required()->minValue(0)->maxValue(365)
                            ->default($settings->payment_term_days)
                            ->suffix(__('sales.form.days'))
                            ->helperText(__('invoices.fields.payment_term_helper')),
                        Textarea::make('payment_terms')->label(__('invoices.fields.extra_payment_terms'))
                            ->rows(3)->columnSpanFull(),
                    ]),
            ]);
    }
}
