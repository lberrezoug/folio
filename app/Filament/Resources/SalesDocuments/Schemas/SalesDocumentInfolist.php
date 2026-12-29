<?php

namespace App\Filament\Resources\SalesDocuments\Schemas;

use App\Filament\Resources\SalesDocuments\Actions\PreparedMissionActions;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Support\AmountInWords;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class SalesDocumentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('sales.infolist.document'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('number')->label(__('sales.fields.number'))->placeholder(__('sales.infolist.draft_number')),
                        TextEntry::make('status')->label(__('sales.fields.status'))->badge(),
                        TextEntry::make('api_token_name')->label(__('api.origin.label'))->badge()->color('info')
                            ->visible(fn (SalesDocument $record): bool => $record->api_token_name !== null),
                        TextEntry::make('sourceQuote.number')->label(__('sales.fields.source_quote'))->placeholder('—')
                            ->visible(fn (SalesDocument $record): bool => $record->source_quote_id !== null),
                        TextEntry::make('company.legal_name')->label(__('sales.fields.company')),
                        TextEntry::make('contact.full_name')->label(__('sales.fields.contact'))->placeholder('—'),
                        TextEntry::make('opportunity.title')->label(__('sales.fields.opportunity'))->placeholder('—'),
                        TextEntry::make('subject')->label(__('sales.fields.subject'))->columnSpanFull(),
                        TextEntry::make('issued_on')->label(__('sales.fields.date'))->date()->placeholder('—'),
                        TextEntry::make('valid_until')->label(__('sales.fields.valid_until'))->date()->placeholder('—'),
                        TextEntry::make('accepted_at')->label(__('sales.fields.accepted_at'))->date()->placeholder('—'),
                        TextEntry::make('sent_at')->label(__('sales.fields.sent_at'))->dateTime()->placeholder('—'),
                        TextEntry::make('termsVersion.version')->label(__('sales.fields.terms_version'))
                            ->formatStateUsing(fn (int|string $state): string => __('sales.infolist.terms_version_value', ['version' => $state]))
                            ->placeholder('—'),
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
                                    ->formatStateUsing(fn (SalesDocumentLine $record): string => $record->displayQuantity()),
                                TextEntry::make('unit')->label(__('sales.fields.unit')),
                                TextEntry::make('unit_price')->label(__('sales.fields.unit_price'))
                                    // No formatting of an empty state: the placeholder shows instead.
                                    ->placeholder(__('sales.price_missing'))
                                    ->formatStateUsing(fn (SalesDocumentLine $record): string => Money::format($record->unit_price)),
                                TextEntry::make('total')->label(__('sales.fields.total'))
                                    ->formatStateUsing(fn (SalesDocumentLine $record): string => Money::format($record->total)),
                            ]),
                        TextEntry::make('total')->label(__('sales.fields.total'))
                            ->formatStateUsing(fn (SalesDocument $record): string => Money::format($record->total))
                            ->helperText(fn (SalesDocument $record): string => ucfirst(AmountInWords::dinars($record->total)).'.'),
                    ]),
                Section::make(__('sales.prepared_mission.section'))
                    ->key('prepared-mission')
                    ->description(__('sales.prepared_mission.description'))
                    ->visible(fn (SalesDocument $record): bool => $record->preparedMission !== null)
                    ->headerActions([PreparedMissionActions::create(), PreparedMissionActions::delete()])
                    ->schema([
                        TextEntry::make('preparedMission.api_token_name')->label(__('api.origin.label'))->badge()->color('info'),
                        TextEntry::make('preparedMission.title')->label(__('missions.fields.title')),
                        TextEntry::make('prepared_tasks')->label(__('missions.tasks.title'))
                            ->state(fn (SalesDocument $record): array => array_map(
                                // A task may have been added later by another program.
                                fn (array $task): string => $task['title'].(($task['token'] ?? $record->preparedMission?->api_token_name) === $record->preparedMission?->api_token_name
                                    ? '' : ' - '.__('api.origin.by', ['name' => $task['token'] ?? ''])),
                                $record->preparedMission->tasks ?? [],
                            ))
                            ->listWithLineBreaks()->bulleted(),
                    ]),
                Section::make(__('sales.infolist.payment_terms_section'))
                    ->collapsible()
                    ->schema([
                        TextEntry::make('payment_terms')->label(__('sales.fields.payment_terms'))->hiddenLabel()->placeholder('—')
                            ->state(fn (SalesDocument $record): array => array_values(array_filter(
                                preg_split('/\R/', $record->payment_terms ?? '') ?: [],
                                fn (string $line): bool => trim($line) !== '',
                            )))
                            ->listWithLineBreaks()
                            ->bulleted(),
                        TextEntry::make('validity_days')->label(__('sales.fields.validity'))->suffix(' '.__('sales.form.days')),
                    ]),
            ]);
    }
}
