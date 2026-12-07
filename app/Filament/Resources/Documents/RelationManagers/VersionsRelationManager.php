<?php

namespace App\Filament\Resources\Documents\RelationManagers;

use App\Models\DocumentVersion;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

/**
 * History of a document's finalized versions: each keeps its PDF and its fingerprint.
 */
class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('documents.versions.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('documents.versions.model_label');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading(__('documents.versions.empty_heading'))
            ->emptyStateDescription(__('documents.versions.empty_description'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->reorder()->with('author'))
            ->defaultSort('version', 'desc')
            ->columns([
                TextColumn::make('version')->label(__('documents.versions.version'))->formatStateUsing(fn (int $state): string => "v{$state}"),
                TextColumn::make('finalized_at')->label(__('documents.versions.finalized_at'))->dateTime('d/m/Y H:i'),
                TextColumn::make('author.name')->label(__('documents.versions.by'))->placeholder('—'),
                TextColumn::make('page_count')->label(__('documents.versions.pages'))->alignEnd(),
                TextColumn::make('pdf_size')->label(__('documents.versions.size'))->alignEnd()
                    ->formatStateUsing(fn (int $state): string => Number::fileSize($state, precision: 0)),
                TextColumn::make('pdf_sha256')->label(__('documents.versions.fingerprint'))
                    ->formatStateUsing(fn (string $state): string => substr($state, 0, 12).'…')
                    ->tooltip(fn (DocumentVersion $record): string => $record->pdf_sha256)
                    ->copyable()->copyableState(fn (DocumentVersion $record): string => $record->pdf_sha256)
                    ->fontFamily('mono'),
                TextColumn::make('sent_at')->label(__('documents.versions.sent_at'))->dateTime('d/m/Y H:i')->placeholder(__('documents.versions.not_sent'))
                    ->description(fn (DocumentVersion $record): ?string => $record->sent_to),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('documents.versions.download'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (DocumentVersion $record): string => route('filament.app.documents.versions.download', ['version' => $record])),
            ]);
    }
}
