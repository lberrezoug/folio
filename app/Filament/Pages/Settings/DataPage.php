<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\PasswordConfirmation;
use App\Jobs\RunDataReset;
use App\Models\User;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\RestoreState;
use App\Support\Data\DemoData;
use App\Support\Data\ResetState;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Demo data on an empty database, and reset of the business data, reserved to
 * the owner. The reset needs an acknowledgement, a typed word and the password,
 * and runs in the background after a backup.
 */
class DataPage extends Page
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.data';

    protected static string|BackedEnum|null $navigationIcon = 'folio-layers';

    protected static ?string $slug = 'parametres/donnees';

    public static function getNavigationLabel(): string
    {
        return __('data.navigation');
    }

    public function getTitle(): string
    {
        return __('data.title');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isOwner();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('loadDemo')
                ->label(__('data.demo.action'))
                ->icon(Heroicon::OutlinedSparkles)
                ->requiresConfirmation()
                ->modalDescription(__('data.demo.modal_description'))
                ->disabled(fn (DemoData $demo): bool => $this->isBusy() || ! $demo->isAvailable())
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (DemoData $demo): void {
                    if ($this->isBusy() || ! $demo->isAvailable()) {
                        return;
                    }

                    $demo->load();
                    $this->log('demo loaded', 'Chargement des données de démonstration');

                    Notification::make()->success()->title(__('data.demo.done'))->send();
                }),
            Action::make('reset')
                ->label(__('data.reset.action'))
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->modalHeading(__('data.reset.action'))
                ->modalDescription(__('data.reset.modal_description'))
                ->modalSubmitActionLabel(__('data.reset.action'))
                ->disabled(fn (): bool => $this->isBusy())
                ->schema([
                    Checkbox::make('catalogue')->label(__('data.reset.catalogue')),
                    Checkbox::make('acknowledge')
                        ->label(__('data.reset.acknowledge'))
                        ->accepted()
                        ->dehydrated(false),
                    TextInput::make('confirmation')
                        ->label(__('data.reset.type_word', ['word' => __('data.reset.word')]))
                        ->required()
                        ->in([__('data.reset.word')])
                        ->validationMessages(['in' => __('backups.restore.wrong_word')])
                        ->dehydrated(false),
                    PasswordConfirmation::field(),
                ])
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (array $data, ResetState $reset): void {
                    if ($this->isBusy()) {
                        return;
                    }

                    /** @var User $user */
                    $user = Auth::user();

                    $this->log('reset requested', 'Remise à zéro demandée');
                    $reset->set(ResetState::PENDING);
                    RunDataReset::dispatch((bool) ($data['catalogue'] ?? false), $user->email);

                    Notification::make()->success()->title(__('data.reset.queued'))->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'reset' => app(ResetState::class)->current(),
            'available' => app(DemoData::class)->isAvailable(),
        ];
    }

    private function isBusy(): bool
    {
        return app(ResetState::class)->isPending()
            || app(RestoreState::class)->isPending()
            || app(ManualBackup::class)->state() === ManualBackup::PENDING;
    }

    private function log(string $event, string $description): void
    {
        activity('compliance')->causedBy(Auth::user())->event($event)->log($description);
    }
}
