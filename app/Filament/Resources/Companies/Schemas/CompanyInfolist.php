<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Enums\Area;
use App\Models\Company;
use App\Support\Locales;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompanyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('companies.sections.client_file'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('legal_name')->label(__('companies.fields.legal_name')),
                        TextEntry::make('api_token_name')->label(__('api.origin.label'))->badge()->color('info')
                            ->visible(fn (Company $record): bool => $record->api_token_name !== null),
                        TextEntry::make('legal_form')->label(__('companies.fields.legal_form'))->placeholder('—'),
                        TextEntry::make('source')->label(__('companies.fields.origin'))->placeholder('—'),
                        TextEntry::make('locale')->label(__('companies.fields.locale'))
                            ->state(fn (Company $record): string => Locales::options()[$record->locale ?? Locales::forClient()] ?? (string) $record->locale),
                        TextEntry::make('address')->label(__('companies.fields.address'))->placeholder('—')->columnSpanFull(),
                        TextEntry::make('nif')->label('NIF')->placeholder('—'),
                        TextEntry::make('rc')->label('RC')->placeholder('—'),
                        TextEntry::make('nis')->label('NIS')->placeholder('—'),
                    ]),
                Section::make(__('companies.sections.purchasing'))
                    ->columns(3)
                    ->schema([
                        IconEntry::make('purchase_order_required')->label(__('companies.fields.purchase_order_required'))->boolean(),
                        IconEntry::make('proforma_required')->label(__('companies.fields.proforma_required'))->boolean(),
                        TextEntry::make('observed_payment_days')->visible(fn (): bool => auth()->user()?->canView(Area::Accounting) ?? false)->label(__('companies.fields.observed_days_short'))->suffix(' '.__('companies.units.days'))->placeholder('—'),
                        TextEntry::make('usual_payment_method')->visible(fn (): bool => auth()->user()?->canView(Area::Accounting) ?? false)->label(__('companies.fields.payment_method'))->placeholder('—'),
                        TextEntry::make('purchasing_process')->label(__('companies.fields.purchasing_process'))->placeholder('—')->columnSpan(2),
                    ]),
                Section::make(__('companies.sections.notes'))
                    ->collapsible()
                    ->schema([
                        TextEntry::make('notes')->hiddenLabel()->placeholder(__('companies.infolist.no_notes')),
                    ]),
            ]);
    }
}
