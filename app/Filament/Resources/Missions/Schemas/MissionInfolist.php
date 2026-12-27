<?php

namespace App\Filament\Resources\Missions\Schemas;

use App\Models\Mission;
use App\Models\SalesDocumentLine;
use App\Support\Duration;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class MissionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('missions.sections.mission'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('title')->label(__('missions.fields.title'))->columnSpanFull(),
                        TextEntry::make('status')->label(__('missions.fields.status'))->badge(),
                        TextEntry::make('api_token_name')->label(__('api.origin.label'))->badge()->color('info')
                            ->visible(fn (Mission $record): bool => $record->api_token_name !== null),
                        TextEntry::make('company.legal_name')->label(__('missions.fields.company')),
                        TextEntry::make('contact.full_name')->label(__('missions.fields.contact'))->placeholder('—'),
                        TextEntry::make('quote.number')->label(__('missions.fields.quote'))->placeholder('—'),
                        TextEntry::make('contract.number')->label(__('missions.fields.contract'))->placeholder('—'),
                        TextEntry::make('daily_rate')->label(__('missions.fields.daily_rate'))
                            ->formatStateUsing(fn (Mission $record): string => $record->daily_rate !== null ? Money::format($record->daily_rate) : '—'),
                        TextEntry::make('starts_on')->label(__('missions.fields.starts_on'))->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('planned_end_on')->label(__('missions.fields.planned_end_on'))->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('ended_on')->label(__('missions.fields.ended_on'))->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('time_total')->label(__('missions.fields.time_total'))
                            ->state(fn (Mission $record): string => Duration::hours((int) $record->timeEntries()->sum('minutes'))),
                    ]),
                // Read from the quote, never copied: both always say the same thing. No price here.
                Section::make(__('missions.sections.services'))
                    ->description(__('missions.sections.services_help'))
                    ->collapsible()
                    ->visible(fn (Mission $record): bool => $record->quote?->lines->isNotEmpty() ?? false)
                    ->schema([
                        RepeatableEntry::make('quote.lines')->label(__('missions.sections.services'))->hiddenLabel()
                            ->table([
                                TableColumn::make(__('sales.fields.description')),
                                TableColumn::make(__('sales.fields.quantity_short')),
                                TableColumn::make(__('sales.fields.unit')),
                            ])
                            ->schema([
                                TextEntry::make('description')->label(__('sales.fields.description'))
                                    ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(nl2br(e($state)))),
                                TextEntry::make('quantity')->label(__('sales.fields.quantity_short'))
                                    ->formatStateUsing(fn (SalesDocumentLine $record): string => $record->displayQuantity()),
                                TextEntry::make('unit')->label(__('sales.fields.unit')),
                            ]),
                    ]),
            ]);
    }
}
