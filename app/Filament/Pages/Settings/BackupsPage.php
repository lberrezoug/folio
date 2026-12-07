<?php

namespace App\Filament\Pages\Settings;

use App\Exceptions\RestoreFailed;
use App\Filament\Support\PasswordConfirmation;
use App\Jobs\RunRestore;
use App\Models\User;
use App\Support\Backup\BackupArchives;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\Restorer;
use App\Support\Backup\RestoreState;
use App\Support\Data\ResetState;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Backups, reserved to the owner: list of the archives, manual run in the
 * background, download after the password is typed again. Both operations are
 * logged in the "compliance" log. A restore needs the password and a
 * typed confirmation, and runs in the background.
 */
class BackupsPage extends Page
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.backups';

    protected static string|BackedEnum|null $navigationIcon = 'folio-shield';

    protected static ?string $slug = 'parametres/sauvegardes';

    protected static ?int $navigationSort = 79;

    public static function getNavigationLabel(): string
    {
        return __('backups.navigation');
    }

    public function getTitle(): string
    {
        return __('backups.title');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isOwner();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runBackup')
                ->label(__('backups.run.action'))
                ->icon(Heroicon::OutlinedPlay)
                ->requiresConfirmation()
                ->modalDescription(__('backups.run.modal_description'))
                ->disabled(fn (ManualBackup $backup, RestoreState $restore, ResetState $reset): bool => $backup->state() === ManualBackup::PENDING || $restore->isPending() || $reset->isPending())
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (ManualBackup $backup): void {
                    if (! $backup->request()) {
                        return;
                    }

                    $this->log('requested', 'Sauvegarde manuelle demandée');

                    Notification::make()->success()->title(__('backups.run.queued'))->send();
                }),
        ];
    }

    public function downloadAction(): Action
    {
        return Action::make('download')
            ->label(__('backups.download.action'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->link()
            ->modalHeading(__('backups.download.action'))
            ->modalDescription(__('backups.download.modal_description'))
            ->modalSubmitActionLabel(__('backups.download.action'))
            ->schema([PasswordConfirmation::field()])
            ->authorize(fn (): bool => static::canAccess())
            ->action(function (array $arguments, BackupArchives $archives): void {
                $archive = $archives->find((string) ($arguments['archive'] ?? ''));

                if ($archive === null) {
                    Notification::make()->danger()->title(__('backups.download.gone'))->send();

                    return;
                }

                $this->log('exported', 'Téléchargement d\'une sauvegarde', ['archive' => $archive['name']]);

                /** @var User $user */
                $user = Auth::user();

                $this->redirect($archives->downloadUrl($archive['id'], $user));
            });
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')
            ->label(__('backups.restore.action'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->link()
            ->color('danger')
            ->modalHeading(__('backups.restore.action'))
            ->modalDescription(__('backups.restore.modal_description'))
            ->modalSubmitActionLabel(__('backups.restore.action'))
            ->schema(fn (array $arguments): array => [
                SchemaView::make('filament.pages.restore-preview')
                    ->viewData(fn (Get $get): array => $this->restorePreview(
                        (string) ($arguments['archive'] ?? ''),
                        $get('archive_password'),
                        $get('old_app_key'),
                    )),
                Section::make(__('backups.restore.elsewhere'))
                    ->description(__('backups.restore.elsewhere_help'))
                    ->collapsed()
                    ->schema([
                        TextInput::make('archive_password')
                            ->label(__('backups.restore.archive_password'))
                            ->password()
                            ->autocomplete('off')
                            ->maxLength(255)
                            ->live(onBlur: true),
                        TextInput::make('old_app_key')
                            ->label(__('backups.restore.old_app_key'))
                            ->password()
                            ->autocomplete('off')
                            ->maxLength(255)
                            ->live(onBlur: true),
                    ]),
                Checkbox::make('accept_losses')
                    ->label(__('backups.restore.accept_losses'))
                    ->accepted()
                    ->dehydrated(false),
                TextInput::make('confirmation')
                    ->label(__('backups.restore.type_word', ['word' => __('backups.restore.word')]))
                    ->required()
                    ->in([__('backups.restore.word')])
                    ->validationMessages(['in' => __('backups.restore.wrong_word')])
                    ->dehydrated(false),
                PasswordConfirmation::field(),
            ])
            ->authorize(fn (): bool => static::canAccess())
            ->action(function (array $arguments, array $data, BackupArchives $archives, RestoreState $restore, ManualBackup $backup): void {
                $archive = $archives->find((string) ($arguments['archive'] ?? ''));

                if ($archive === null || $restore->isPending() || app(ResetState::class)->isPending() || $backup->state() === ManualBackup::PENDING) {
                    Notification::make()->danger()
                        ->title(__($archive === null ? 'backups.download.gone' : 'backups.restore.busy'))
                        ->send();

                    return;
                }

                /** @var User $user */
                $user = Auth::user();

                $this->log('restore requested', 'Restauration demandée', ['archive' => $archive['name']]);
                $restore->set(RestoreState::PENDING);
                RunRestore::dispatch($archive['id'], $user->email, $data['archive_password'] ?? null, $data['old_app_key'] ?? null);

                Notification::make()->success()->title(__('backups.restore.queued'))->send();
            });
    }

    /**
     * @return array{preview: array{name: string, date: string, documents: list<string>, payments: int}|null, error: string|null}
     */
    private function restorePreview(string $id, ?string $password, ?string $oldKey): array
    {
        try {
            return ['preview' => app(Restorer::class)->preview($id, $password, $oldKey), 'error' => null];
        } catch (RestoreFailed $exception) {
            return ['preview' => null, 'error' => $exception->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $archives = app(BackupArchives::class);

        return [
            'archives' => $archives->all(),
            'unreachable' => $archives->unreachableDisks(),
            'state' => app(ManualBackup::class)->state(),
            'restore' => app(RestoreState::class)->current(),
        ];
    }

    /**
     * @param  array<string, string>  $properties
     */
    private function log(string $event, string $description, array $properties = []): void
    {
        activity('compliance')
            ->causedBy(Auth::user())
            ->event($event)
            ->withProperties($properties)
            ->log($description);
    }
}
