<?php

namespace App\Filament\Resources\Templates;

use App\Actions\Templates\DeleteTemplate;
use App\Models\Template;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;

/**
 * Actions shared by the list and the edit page of the templates.
 */
final class Actions
{
    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription(fn (Template $record): string => __(
                $record->isUsedByFolio() ? 'templates.delete.warning_used' : 'templates.delete.warning',
            ))
            ->failureNotification(Notification::make()->danger()
                ->title(__('templates.delete.in_use'))
                ->body(__('templates.delete.in_use_help')))
            ->using(fn (Template $record): bool => app(DeleteTemplate::class)->handle($record));
    }
}
