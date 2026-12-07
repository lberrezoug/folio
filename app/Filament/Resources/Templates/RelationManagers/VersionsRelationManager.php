<?php

namespace App\Filament\Resources\Templates\RelationManagers;

use App\Actions\Templates\RestoreTemplateVersion;
use App\Enums\Area;
use App\Exceptions\TemplateRenderException;
use App\Models\Template;
use App\Models\TemplateVersion;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('templates.versions.title');
    }

    protected static function getModelLabel(): ?string
    {
        return __('templates.versions.model_label');
    }

    public function table(Table $table): Table
    {
        return $table
            // The relation sorts by ascending version: remove that sort so that
            // defaultSort (most recent first) applies.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->reorder())
            ->defaultSort('version', 'desc')
            ->columns([
                TextColumn::make('version')->label(__('templates.versions.version'))->sortable(),
                TextColumn::make('created_at')->label(__('templates.versions.date'))->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('author.name')->label(__('templates.versions.author'))->placeholder('—'),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label(__('templates.versions.restore.label'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (TemplateVersion $record): bool => (bool) auth()->user()?->canWrite(Area::Catalog)
                        && $record->version !== $this->getOwnerRecord()->getAttribute('version'))
                    ->requiresConfirmation()
                    ->modalDescription(__('templates.versions.restore.description'))
                    ->action(function (TemplateVersion $record): void {
                        /** @var Template $template */
                        $template = $this->getOwnerRecord();

                        try {
                            app(RestoreTemplateVersion::class)->handle($template, $record, auth()->user());
                        } catch (TemplateRenderException $e) {
                            Notification::make()->danger()->title(__('templates.versions.restore.failed'))->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title(__('templates.versions.restored', ['version' => $record->version]))->send();
                        $this->dispatch('refreshForm');
                    }),
            ]);
    }
}
