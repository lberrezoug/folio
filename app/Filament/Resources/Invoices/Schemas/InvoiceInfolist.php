<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\AmountInWords;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class InvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('invoices.infolist.invoice'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('number')->label(__('sales.fields.number'))->placeholder(__('sales.infolist.draft_number')),
                        TextEntry::make('status')->label(__('sales.fields.status'))->badge(),
                        TextEntry::make('type')->label(__('invoices.fields.type')),
                        TextEntry::make('api_token_name')->label(__('api.origin.label'))->badge()->color('info')
                            ->visible(fn (Invoice $record): bool => $record->api_token_name !== null),
                        TextEntry::make('company.legal_name')->label(__('sales.fields.company')),
                        TextEntry::make('contact.full_name')->label(__('sales.fields.contact'))->placeholder('—'),
                        TextEntry::make('quote.number')->label(__('invoices.fields.quote_reference'))->placeholder('—'),
                        TextEntry::make('subject')->label(__('sales.fields.subject'))->columnSpanFull(),
                        TextEntry::make('issued_on')->label(__('sales.fields.date'))->date()->placeholder('—'),
                        TextEntry::make('due_on')->label(__('invoices.fields.due_on'))->date()->placeholder('—'),
                        TextEntry::make('opportunity.title')->label(__('sales.fields.opportunity'))->placeholder('—'),
                    ]),
                Section::make(__('sales.fields.lines'))
                    ->schema([
                        RepeatableEntry::make('lines')->label(__('sales.fields.lines'))->hiddenLabel()
                            ->table([
                                TableColumn::make(__('sales.fields.description')),
                                TableColumn::make(__('sales.fields.quantity_short')),
                                TableColumn::make(__('sales.fields.unit')),
                                TableColumn::make(__('sales.fields.unit_price')),
                                TableColumn::make(__('sales.fields.total')),
                            ])
                            ->schema([
                                TextEntry::make('description')->label(__('sales.fields.description'))
                                    ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(nl2br(e($state)))),
                                TextEntry::make('quantity')->label(__('sales.fields.quantity_short'))
                                    ->formatStateUsing(fn (InvoiceLine $record): string => $record->isDeduction() ? '' : $record->displayQuantity()),
                                TextEntry::make('unit')->label(__('sales.fields.unit'))
                                    ->formatStateUsing(fn (InvoiceLine $record): string => $record->isDeduction() ? '' : $record->unit->getLabel()),
                                TextEntry::make('unit_price')->label(__('sales.fields.unit_price'))->placeholder(__('sales.price_missing'))
                                    ->formatStateUsing(fn (InvoiceLine $record): string => $record->isDeduction() ? '' : Money::format($record->unit_price)),
                                TextEntry::make('total')->label(__('sales.fields.total'))
                                    ->formatStateUsing(fn (InvoiceLine $record): string => Money::format($record->total)),
                            ]),
                    ]),
                Section::make(__('invoices.infolist.amounts'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('total')->label(__('invoices.infolist.net_payable'))
                            ->formatStateUsing(fn (Invoice $record): string => Money::format($record->total))
                            ->helperText(fn (Invoice $record): string => ucfirst(AmountInWords::dinars($record->total)).'.'),
                        TextEntry::make('paid_total')->label(__('invoices.infolist.collected'))
                            ->formatStateUsing(fn (Invoice $record): string => Money::format($record->paid_total)),
                        TextEntry::make('credited_total')->label(__('invoices.infolist.credit_notes'))
                            ->formatStateUsing(fn (Invoice $record): string => Money::format($record->credited_total)),
                        TextEntry::make('remaining')->label(__('invoices.fields.remaining'))
                            ->state(fn (Invoice $record): string => Money::format($record->remaining())),
                    ]),
            ]);
    }
}
