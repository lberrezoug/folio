<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\PasswordConfirmation;
use App\Models\User;
use App\Support\Compliance\FullDataExport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Full data export (JSON and CSV, attached files included), reserved to the
 * owner: the accountant may only export invoices and payments.
 * Password requested again, operation logged in the "compliance" log.
 */
class DataExportPage extends Page
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.data-export';

    protected static string|BackedEnum|null $navigationIcon = 'folio-archive-down';

    protected static ?string $slug = 'parametres/export-donnees';

    protected static ?int $navigationSort = 80;

    public static function getNavigationLabel(): string
    {
        return __('settings.data_export.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.data_export.title');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isOwner();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAll')
                ->label(__('settings.data_export.action'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->modalHeading(__('settings.data_export.action'))
                ->modalDescription(__('settings.data_export.modal_description'))
                ->modalSubmitActionLabel(__('settings.data_export.submit'))
                ->schema([PasswordConfirmation::field()])
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (FullDataExport $export): void {
                    /** @var User $user */
                    $user = Auth::user();
                    $path = $export->build();

                    activity('compliance')
                        ->causedBy($user)
                        ->event('exported')
                        ->withProperties(['format' => 'zip (json, csv, fichiers)'])
                        ->log('Export complet des données');

                    $this->redirect($export->downloadUrl($path, $user));
                }),
        ];
    }
}
