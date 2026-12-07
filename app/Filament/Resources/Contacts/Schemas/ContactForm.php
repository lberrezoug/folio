<?php

namespace App\Filament\Resources\Contacts\Schemas;

use App\Support\Locales;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContactForm
{
    /**
     * @param  bool  $withCompany  false in the company page, where the company is already known.
     */
    public static function configure(Schema $schema, bool $withCompany = true): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('contacts.sections.identity'))
                    ->columns(2)
                    ->schema([
                        Select::make('company_id')->label(__('contacts.fields.company'))
                            ->relationship('company', 'legal_name')
                            ->searchable()->preload()->required()
                            ->visible($withCompany)
                            ->columnSpanFull(),
                        TextInput::make('first_name')->label(__('contacts.fields.first_name'))->maxLength(100),
                        TextInput::make('last_name')->label(__('contacts.fields.last_name'))->required()->maxLength(100),
                        TextInput::make('job_title')->label(__('contacts.fields.job_title'))->maxLength(150)->columnSpanFull(),
                        Select::make('locale')->label(__('contacts.fields.locale'))
                            ->options(fn (): array => Locales::options())->in(Locales::codes())
                            ->placeholder(__('contacts.fields.locale_company'))
                            ->helperText(__('contacts.helpers.locale')),
                    ]),
                Section::make(__('contacts.sections.contact_details'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')->label(__('contacts.fields.email'))->email()->maxLength(255)->helperText(__('contacts.helpers.encrypted')),
                        TextInput::make('phone')->label(__('contacts.fields.phone'))->tel()->maxLength(30)->helperText(__('contacts.helpers.encrypted')),
                        Toggle::make('is_signatory')->label(__('contacts.fields.is_signatory')),
                        Toggle::make('is_billing_contact')->label(__('contacts.fields.is_billing_contact')),
                    ]),
            ]);
    }
}
