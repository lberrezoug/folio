<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\UserAdministration;
use App\Actions\Users\UserAdministrationException;
use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\PasswordConfirmation;
use App\Models\User;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->inviteAction(),
            $this->showInvitationLinkAction(),
        ];
    }

    /**
     * The owner never chooses the password: they invite, and the person
     * sets it themselves by opening the link.
     */
    private function inviteAction(): Action
    {
        return Action::make('invite')
            ->label(__('users.invite.label'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalHeading(__('users.invite.heading'))
            ->modalDescription(__('users.invite.description'))
            ->modalSubmitActionLabel(__('users.invite.label'))
            ->schema([
                TextInput::make('name')->label(__('users.invite.full_name'))->required()->maxLength(255),
                TextInput::make('email')->label(__('common.email'))->email()->required()->maxLength(255),
                Select::make('role')->label(__('common.role'))->options(Role::class)->required()->native(false)
                    ->default(Role::Accountant->value),
                Select::make('locale')->label(__('locales.field'))->options(Locales::options())
                    ->default(fn (): string => Locales::resolve(auth()->user()?->locale))
                    ->required()->native(false)->in(Locales::codes()),
                PasswordConfirmation::field(),
            ])
            ->visible(fn (): bool => Gate::allows('create', User::class))
            ->action(function (array $data): void {
                $role = $data['role'] instanceof Role ? $data['role'] : Role::from((string) $data['role']);

                try {
                    $issued = app(UserAdministration::class)->invite(
                        UserResource::actor(),
                        (string) $data['name'],
                        (string) $data['email'],
                        $role,
                        (string) $data['locale'],
                    );
                } catch (UserAdministrationException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title(__('users.invite.created'))->success()->send();

                $this->replaceMountedAction('showInvitationLink', [
                    'url' => $issued->url,
                    'email' => $issued->invitation->email,
                ]);
            });
    }

    /**
     * Shows the link only once (it is never read back from the database). This action
     * only exists when mounted with a link by the "invite" action.
     */
    private function showInvitationLinkAction(): Action
    {
        return Action::make('showInvitationLink')
            ->label(__('users.invitation_link.label'))
            ->modalHeading(__('users.invitation_link.label'))
            ->modalDescription(fn (array $arguments): string => __('users.invitation_link.description', ['email' => $arguments['email'] ?? '']))
            ->fillForm(fn (array $arguments): array => ['url' => $arguments['url'] ?? ''])
            ->schema([
                TextInput::make('url')->label(__('users.invitation_link.field'))
                    ->readOnly()
                    ->copyable(copyMessage: __('users.invitation_link.copied'), copyMessageDuration: 2000),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('common.close'))
            ->visible(fn (array $arguments): bool => filled($arguments['url'] ?? null));
    }
}
