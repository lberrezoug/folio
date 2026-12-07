<?php

namespace App\Filament\Resources\Users;

use App\Actions\Users\UserAdministration;
use App\Actions\Users\UserAdministrationException;
use App\Enums\Role;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\PasswordConfirmation;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Folio accounts, reserved to owners (UserPolicy). No direct creation
 * or password entered by someone else: invite instead (see ListUsers). Each sensitive
 * action asks again for the author's password and goes through UserAdministration,
 * which carries the safeguards (last owner, own account) and the log.
 */
class UserResource extends Resource
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use SentenceCaseLabels;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-users';

    protected static ?int $navigationSort = 80;

    protected static ?string $slug = 'utilisateurs';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('users.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('users.navigation');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('common.name'))->searchable()->sortable(),
                TextColumn::make('email')->label(__('common.email'))->searchable(),
                TextColumn::make('role')->label(__('common.role'))->badge(),
                TextColumn::make('status')->label(__('common.status'))->badge()
                    ->state(fn (User $record): string => $record->isActive() ? __('users.status.active') : __('users.status.deactivated'))
                    ->color(fn (User $record): string => $record->isActive() ? 'success' : 'gray'),
                IconColumn::make('can_invoice')->label(__('users.invoicing.column'))->boolean()
                    ->state(fn (User $record): ?bool => $record->role->canBeGrantedInvoicing() ? $record->can_invoice : null),
                IconColumn::make('two_factor')->label('2FA')->boolean()
                    ->state(fn (User $record): bool => $record->hasMfa()),
                TextColumn::make('created_at')->label(__('users.created_at'))->date()->sortable(),
            ])
            ->recordActions([
                self::changeRoleAction(),
                self::invoicingAction(),
                self::resetMfaAction(),
                self::deactivateAction(),
                self::reactivateAction(),
                self::deleteAction(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
        ];
    }

    public static function actor(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * Runs a UserAdministration operation: a business refusal becomes an
     * error notification, never an error page.
     */
    public static function run(Closure $operation, string $success): bool
    {
        try {
            $operation();
        } catch (UserAdministrationException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return false;
        }

        Notification::make()->title($success)->success()->send();

        return true;
    }

    private static function changeRoleAction(): Action
    {
        return Action::make('changeRole')
            ->label(__('users.change_role.label'))
            ->icon(Heroicon::OutlinedKey)
            ->modalHeading(fn (User $record): string => __('users.change_role.heading', ['name' => $record->name]))
            ->fillForm(fn (User $record): array => ['role' => $record->role->value])
            ->schema([
                Select::make('role')->label(__('common.role'))->options(Role::class)->required()->native(false),
                PasswordConfirmation::field(),
            ])
            ->visible(fn (User $record): bool => Gate::allows('update', $record))
            ->action(function (array $data, User $record): void {
                $role = $data['role'] instanceof Role ? $data['role'] : Role::from((string) $data['role']);

                self::run(
                    fn () => app(UserAdministration::class)->changeRole(self::actor(), $record, $role),
                    __('users.change_role.done'),
                );
            });
    }

    private static function invoicingAction(): Action
    {
        return Action::make('invoicing')
            ->label(__('users.invoicing.label'))
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->modalHeading(fn (User $record): string => __('users.invoicing.heading', ['name' => $record->name]))
            ->modalDescription(__('users.invoicing.description'))
            ->fillForm(fn (User $record): array => ['can_invoice' => $record->can_invoice])
            ->schema([
                Toggle::make('can_invoice')->label(__('users.invoicing.field')),
                PasswordConfirmation::field(),
            ])
            ->visible(fn (User $record): bool => $record->role->canBeGrantedInvoicing() && Gate::allows('update', $record))
            ->action(function (array $data, User $record): void {
                self::run(
                    fn () => app(UserAdministration::class)->setInvoicing(self::actor(), $record, (bool) ($data['can_invoice'] ?? false)),
                    __('users.invoicing.done'),
                );
            });
    }

    private static function resetMfaAction(): Action
    {
        return Action::make('resetMfa')
            ->label(__('users.reset_mfa.label'))
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('warning')
            ->modalHeading(fn (User $record): string => __('users.reset_mfa.heading', ['name' => $record->name]))
            ->modalDescription(__('users.reset_mfa.description'))
            ->schema([PasswordConfirmation::field()])
            ->visible(fn (User $record): bool => ! $record->isOwner() && Gate::allows('update', $record))
            ->action(function (User $record): void {
                self::run(
                    fn () => app(UserAdministration::class)->resetMfa(self::actor(), $record),
                    __('users.reset_mfa.done'),
                );
            });
    }

    private static function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label(__('users.deactivate.label'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->modalHeading(fn (User $record): string => __('users.deactivate.heading', ['name' => $record->name]))
            ->modalDescription(__('users.deactivate.description'))
            ->schema([PasswordConfirmation::field()])
            ->visible(fn (User $record): bool => $record->isActive() && Gate::allows('update', $record))
            ->action(fn (User $record): bool => self::run(
                fn () => app(UserAdministration::class)->deactivate(self::actor(), $record),
                __('users.deactivate.done'),
            ));
    }

    private static function reactivateAction(): Action
    {
        return Action::make('reactivate')
            ->label(__('users.reactivate.label'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->modalHeading(fn (User $record): string => __('users.reactivate.heading', ['name' => $record->name]))
            ->schema([PasswordConfirmation::field()])
            ->visible(fn (User $record): bool => ! $record->isActive() && Gate::allows('update', $record))
            ->action(fn (User $record): bool => self::run(
                fn () => app(UserAdministration::class)->reactivate(self::actor(), $record),
                __('users.reactivate.done'),
            ));
    }

    private static function deleteAction(): Action
    {
        return Action::make('deleteUser')
            ->label(__('users.delete.label'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->modalHeading(fn (User $record): string => __('users.delete.heading', ['name' => $record->name]))
            ->modalDescription(__('users.delete.description'))
            ->schema([PasswordConfirmation::field()])
            ->visible(fn (User $record): bool => Gate::allows('delete', $record))
            ->action(fn (User $record): bool => self::run(
                fn () => app(UserAdministration::class)->delete(self::actor(), $record),
                __('users.delete.done'),
            ));
    }
}
