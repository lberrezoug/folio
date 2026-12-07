<?php

namespace App\Filament\Resources\Documents\Schemas;

use App\Filament\Support\DocumentPreview;
use App\Models\Document;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class DocumentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('documents.infolist.section'))
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('title')->label(__('documents.fields.title_short'))->columnSpan(2),
                        TextEntry::make('status')->label(__('documents.fields.status'))->badge(),
                        TextEntry::make('type')->label(__('documents.fields.type')),
                        TextEntry::make('company.legal_name')->label(__('documents.fields.company')),
                        TextEntry::make('quote.number')->label(__('documents.fields.quote'))->placeholder(__('documents.infolist.draft_quote')),
                        TextEntry::make('template.name')->label(__('documents.fields.template'))
                            ->formatStateUsing(fn (Document $record, string $state): string => __('documents.infolist.template_version', ['name' => $state, 'version' => $record->template_version])),
                        TextEntry::make('updated_at')->label(__('documents.fields.updated_at'))->dateTime(),
                    ]),
                Section::make('PDF')
                    ->columnSpanFull()
                    ->schema([
                        View::make('filament.documents.preview')
                            ->viewData(fn (?Document $record): array => DocumentPreview::data($record, autosave: false)),
                    ]),
            ]);
    }
}
