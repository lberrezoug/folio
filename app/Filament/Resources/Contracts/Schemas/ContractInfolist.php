<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Models\Contract;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContractInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('contracts.sections.contract'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('number')->label(__('contracts.fields.number'))->placeholder(__('contracts.infolist.draft_number')),
                        TextEntry::make('status')->label(__('contracts.fields.status'))->badge(),
                        TextEntry::make('api_token_name')->label(__('api.origin.label'))->badge()->color('info')
                            ->visible(fn (Contract $record): bool => $record->api_token_name !== null),
                        TextEntry::make('type')->label(__('contracts.fields.type')),
                        TextEntry::make('company.legal_name')->label(__('contracts.fields.company')),
                        TextEntry::make('contact.full_name')->label(__('contracts.fields.contact'))->placeholder('—'),
                        TextEntry::make('parent.number')->label(__('contracts.fields.parent'))->placeholder('—'),
                        TextEntry::make('title')->label(__('contracts.fields.title'))->columnSpanFull(),
                        TextEntry::make('quote.number')->label(__('contracts.fields.linked_quote'))->placeholder('—'),
                        TextEntry::make('file_path')->label(__('contracts.fields.document'))
                            ->formatStateUsing(fn (?string $state): string => $state !== null ? __('contracts.infolist.document_attached') : __('contracts.infolist.document_missing'))
                            ->placeholder(__('contracts.infolist.document_missing')),
                        TextEntry::make('amount')->label(__('contracts.fields.amount'))->placeholder('—')
                            ->formatStateUsing(fn (Contract $record): string => $record->amount !== null ? Money::format($record->amount) : '—'),
                        TextEntry::make('starts_on')->label(__('contracts.fields.starts_on'))->date()->placeholder('—'),
                        TextEntry::make('ends_on')->label(__('contracts.fields.ends_on'))->date()->placeholder('—'),
                        TextEntry::make('issued_on')->label(__('contracts.fields.issued_on'))->date()->placeholder('—'),
                        TextEntry::make('signed_on')->label(__('contracts.fields.signed_on'))->date()->placeholder('—'),
                        TextEntry::make('cancellation_reason')->label(__('contracts.fields.cancellation_reason'))
                            ->visible(fn (Contract $record): bool => filled($record->cancellation_reason))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
