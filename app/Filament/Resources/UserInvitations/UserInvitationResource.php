<?php

namespace App\Filament\Resources\UserInvitations;

use App\Actions\Users\UserAdministration;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\UserInvitations\Pages\ListUserInvitations;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\PasswordConfirmation;
use App\Models\UserInvitation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Invitations sent: pending, accepted, expired or revoked. No invitation
 * is created here (see "Utilisateurs" > Invite); one can only
 * revoke an invitation that is still pending. The link can never be read again.
 */
class UserInvitationResource extends Resource
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use SentenceCaseLabels;

    protected static ?string $model = UserInvitation::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-user-plus';

    protected static ?int $navigationSort = 81;

    protected static ?string $slug = 'invitations';

    public static function getModelLabel(): string
    {
        return __('users.invitations.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users.invitations.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('users.invitations.navigation');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('inviter'))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading(__('users.invitations.empty'))
            ->columns([
                TextColumn::make('name')->label(__('common.name'))->searchable(),
                TextColumn::make('email')->label(__('common.email'))->searchable(),
                TextColumn::make('role')->label(__('common.role'))->badge(),
                TextColumn::make('status')->label(__('common.status'))->badge()
                    ->state(fn (UserInvitation $record): string => $record->statusLabel())
                    ->color(fn (UserInvitation $record): string => match (true) {
                        $record->accepted_at !== null => 'success',
                        $record->revoked_at !== null, $record->expires_at->isPast() => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('expires_at')->label(__('users.invitations.expires_at'))->dateTime()->sortable(),
                TextColumn::make('inviter.name')->label(__('users.invitations.invited_by'))->placeholder('—'),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('common.revoke'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->modalHeading(__('users.invitations.revoke_heading'))
                    ->modalDescription(__('users.invitations.revoke_description'))
                    ->schema([PasswordConfirmation::field()])
                    ->visible(fn (UserInvitation $record): bool => Gate::allows('update', $record))
                    ->action(fn (UserInvitation $record): bool => UserResource::run(
                        fn () => app(UserAdministration::class)->revokeInvitation(UserResource::actor(), $record),
                        __('users.invitations.revoked'),
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUserInvitations::route('/'),
        ];
    }
}
