<?php

namespace App\Filament\Pages\Security;

use App\Filament\Support\PasswordConfirmation;
use App\Models\ActiveSession;
use App\Models\User;
use App\Support\Auth\UserAgentLabel;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Open sessions ("database" session driver). The owner sees and
 * revokes all sessions, the accountant only their own. Each
 * revocation asks for the password and renews the remember_token of the targeted
 * account, in case an old "remember me" cookie still exists.
 */
class ActiveSessions extends Page implements HasTable
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use InteractsWithTable;

    protected string $view = 'filament.pages.active-sessions';

    protected static string|BackedEnum|null $navigationIcon = 'folio-monitor';

    protected static ?string $slug = 'securite/sessions';

    protected static ?int $navigationSort = 90;

    public static function getNavigationLabel(): string
    {
        return __('settings.sessions.title');
    }

    public function getTitle(): string
    {
        return __('settings.sessions.title');
    }

    public static function canAccess(): bool
    {
        return Auth::user() instanceof User;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->visibleSessions())
            ->defaultSort('last_activity', 'desc')
            ->paginated(false)
            ->emptyStateHeading(__('settings.sessions.empty'))
            ->columns([
                TextColumn::make('user.name')->label(__('settings.sessions.account'))
                    ->visible(fn (): bool => $this->currentUser()->isOwner()),
                TextColumn::make('user_agent')->label(__('settings.sessions.device'))
                    ->formatStateUsing(fn (?string $state): string => UserAgentLabel::summarize($state))
                    ->tooltip(fn (ActiveSession $record): ?string => $record->user_agent)
                    ->description(fn (ActiveSession $record): ?string => $this->isCurrent($record) ? __('settings.sessions.current') : null),
                TextColumn::make('ip_address')->label(__('settings.sessions.ip'))->placeholder('—'),
                TextColumn::make('last_activity')->label(__('settings.sessions.last_activity'))
                    ->formatStateUsing(fn (int $state): string => CarbonImmutable::createFromTimestamp($state)
                        ->timezone('Africa/Algiers')->format('d/m/Y H:i')),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('common.revoke'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->modalHeading(__('settings.sessions.revoke_heading'))
                    ->modalDescription(__('settings.sessions.revoke_description'))
                    ->schema([PasswordConfirmation::field()])
                    ->visible(fn (ActiveSession $record): bool => ! $this->isCurrent($record) && $this->canManage($record))
                    ->action(function (ActiveSession $record): void {
                        abort_unless($this->canManage($record) && ! $this->isCurrent($record), 403);

                        $this->revoke([$record]);

                        Notification::make()->title(__('settings.sessions.revoked'))->success()->send();
                    }),
            ])
            ->headerActions([
                Action::make('logoutOtherSessions')
                    ->label(__('settings.sessions.logout_others'))
                    ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                    ->color('gray')
                    ->modalHeading(__('settings.sessions.logout_others'))
                    ->modalDescription(__('settings.sessions.logout_others_description'))
                    ->schema([PasswordConfirmation::field()])
                    ->action(function (): void {
                        $others = ActiveSession::query()
                            ->with('user')
                            ->where('user_id', $this->currentUser()->id)
                            ->whereKeyNot(session()->getId())
                            ->get()
                            ->all();

                        $this->revoke($others);

                        Notification::make()->title(__('settings.sessions.closed', ['count' => count($others)]))->success()->send();
                    }),
            ]);
    }

    /**
     * @return Builder<ActiveSession>
     */
    private function visibleSessions(): Builder
    {
        $query = ActiveSession::query()->with('user')->whereNotNull('user_id');

        return $this->currentUser()->isOwner()
            ? $query
            : $query->where('user_id', $this->currentUser()->id);
    }

    /**
     * @param  list<ActiveSession>  $sessions
     */
    private function revoke(array $sessions): void
    {
        DB::transaction(function () use ($sessions): void {
            foreach ($sessions as $session) {
                $user = $session->user;

                $session->delete();

                if ($user instanceof User) {
                    $user->forceFill(['remember_token' => Str::random(60)])->save();
                }

                activity('security')
                    ->causedBy($this->currentUser())
                    ->event('deleted')
                    ->withProperties([
                        'utilisateur' => $user?->email,
                        'ip' => $session->ip_address,
                        'appareil' => UserAgentLabel::summarize($session->user_agent),
                    ])
                    ->log('Session révoquée');
            }
        });
    }

    private function canManage(ActiveSession $session): bool
    {
        return $this->currentUser()->isOwner() || $session->user_id === $this->currentUser()->id;
    }

    private function isCurrent(ActiveSession $session): bool
    {
        return hash_equals(session()->getId(), $session->id);
    }

    private function currentUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
