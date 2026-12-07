<?php

namespace App\Filament\Support;

use App\Models\CreditNote;
use App\Models\DocumentLayout;
use App\Models\Invoice;
use App\Models\SalesDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Chooses the layout of one quote, proforma, invoice or credit note. Empty means the
 * default layout of its type. Hidden while no layout is saved.
 */
final class ChooseLayoutAction
{
    public static function make(): Action
    {
        return Action::make('chooseLayout')
            ->label(__('layouts.choose.label'))
            ->icon(Heroicon::OutlinedSwatch)
            ->color('gray')
            ->authorize('chooseLayout')
            ->visible(fn (): bool => DocumentLayout::query()->exists())
            ->modalDescription(__('layouts.choose.description'))
            ->modalSubmitActionLabel(__('layouts.choose.submit'))
            ->fillForm(fn (SalesDocument|Invoice|CreditNote $record): array => ['document_layout_id' => $record->document_layout_id])
            ->schema([
                Select::make('document_layout_id')->label(__('layouts.choose.field'))
                    ->options(fn (): array => DocumentLayout::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder(__('layouts.choose.default'))
                    ->rule('exists:document_layouts,id'),
            ])
            ->action(function (SalesDocument|Invoice|CreditNote $record, array $data): void {
                $id = $data['document_layout_id'] ?? null;

                $record->forceFill(['document_layout_id' => filled($id) ? (int) $id : null])->save();

                Notification::make()->success()->title(__('layouts.choose.saved'))->send();
            });
    }
}
