<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Enums\ApiSharing;
use App\Enums\CompanySource;
use App\Enums\LegalForm;
use App\Models\User;
use App\Support\Locales;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('companies.sections.identification'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('legal_name')->label(__('companies.fields.legal_name'))->required()->maxLength(255),
                        Select::make('legal_form')->label(__('companies.fields.legal_form'))->options(LegalForm::class),
                        Textarea::make('address')->label(__('companies.fields.address'))->rows(3)->maxLength(500)->columnSpanFull(),
                        TextInput::make('nif')->label('NIF')
                            ->helperText(__('companies.helpers.encrypted'))
                            ->regex('/^\d{15,20}$/')
                            ->validationMessages(['regex' => __('companies.validation.nif')]),
                        TextInput::make('rc')->label('RC')->maxLength(50),
                        TextInput::make('nis')->label('NIS')->maxLength(50),
                        Select::make('source')->label(__('companies.fields.source'))->options(CompanySource::class),
                        Select::make('locale')->label(__('companies.fields.locale'))
                            ->options(fn (): array => Locales::options())->in(Locales::codes())
                            ->placeholder(fn (): string => __('companies.fields.locale_default', ['language' => Locales::options()[Locales::forClient()] ?? Locales::forClient()]))
                            ->helperText(__('companies.helpers.locale')),
                        // What leaves Folio is the owner's decision: a hidden field is not saved.
                        Select::make('api_sharing')->label(__('api.sharing.field'))
                            ->options(ApiSharing::class)->default(ApiSharing::Auto->value)
                            ->selectablePlaceholder(false)->required()
                            ->helperText(__('api.sharing.help'))
                            ->visible(fn (): bool => Auth::user() instanceof User && Auth::user()->isOwner()),
                    ]),
                Section::make(__('companies.sections.purchasing'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('purchase_order_required')->label(__('companies.fields.purchase_order_required')),
                        Toggle::make('proforma_required')->label(__('companies.fields.proforma_required')),
                        Textarea::make('purchasing_process')->label(__('companies.fields.purchasing_process'))->rows(3)->maxLength(2000)->columnSpanFull(),
                        TextInput::make('usual_payment_method')->label(__('companies.fields.usual_payment_method'))->maxLength(100),
                        TextInput::make('observed_payment_days')->label(__('companies.fields.observed_payment_days'))
                            ->integer()->minValue(0)->maxValue(365)->suffix(__('companies.units.days')),
                    ]),
                Section::make(__('companies.sections.notes'))
                    ->schema([
                        Textarea::make('notes')->hiddenLabel()->helperText(__('companies.helpers.encrypted_plural'))->rows(4)->maxLength(5000),
                    ]),
            ]);
    }
}
