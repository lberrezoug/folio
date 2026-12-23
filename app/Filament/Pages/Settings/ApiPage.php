<?php

namespace App\Filament\Pages\Settings;

use App\Enums\ApiAbility;
use App\Filament\Support\PasswordConfirmation;
use App\Models\ApiToken;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Support\Api\ApiShareAll;
use App\Support\Api\ApiTokens;
use App\Support\PlainText;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * API, reserved to the owner: on or off, tokens. Turning it on and creating a token
 * ask for the password again. A new token is shown once, until the page is left.
 */
class ApiPage extends Page
{
    private const DURATIONS = [30, 90, 180, 365];

    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.api';

    protected static string|BackedEnum|null $navigationIcon = 'folio-shield';

    protected static ?string $slug = 'parametres/api';

    // Lives in the browser only, never in the session or the database.
    #[Locked]
    public ?string $newToken = null;

    public static function getNavigationLabel(): string
    {
        return __('api.navigation');
    }

    public function getTitle(): string
    {
        return __('api.title');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isOwner();
    }

    public function hideNewToken(): void
    {
        $this->newToken = null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('enable')
                ->label(__('api.enable.action'))
                ->icon(Heroicon::OutlinedPlay)
                ->modalDescription(__('api.enable.modal_description'))
                ->modalSubmitActionLabel(__('api.enable.action'))
                ->schema([PasswordConfirmation::field()])
                ->visible(fn (): bool => ! app(ApiSettings::class)->enabled)
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn () => $this->setEnabled(true)),
            Action::make('disable')
                ->label(__('api.disable.action'))
                ->icon(Heroicon::OutlinedPause)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('api.disable.modal_description'))
                ->visible(fn (): bool => app(ApiSettings::class)->enabled)
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn () => $this->setEnabled(false)),
            Action::make('shareAll')
                ->label(__('api.share_all.action'))
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->color('gray')
                ->modalDescription(__('api.share_all.modal_description'))
                ->modalSubmitActionLabel(__('api.share_all.action'))
                ->schema([PasswordConfirmation::field()])
                ->visible(fn (): bool => ! app(ApiSettings::class)->share_all)
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn () => $this->setShareAll(true)),
            Action::make('shareClients')
                ->label(__('api.share_clients.action'))
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('api.share_clients.modal_description'))
                ->visible(fn (): bool => app(ApiSettings::class)->share_all)
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn () => $this->setShareAll(false)),
            Action::make('dailyLimit')
                ->label(__('api.daily_limit.action'))
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color('gray')
                ->modalDescription(__('api.daily_limit.modal_description'))
                ->fillForm(fn (): array => ['daily_actions' => app(ApiSettings::class)->daily_actions])
                ->schema([
                    TextInput::make('daily_actions')->label(__('api.daily_limit.field'))
                        ->integer()->required()->minValue(1)->maxValue(1000),
                    PasswordConfirmation::field(),
                ])
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (array $data): void {
                    $settings = app(ApiSettings::class);
                    $from = $settings->daily_actions;
                    $settings->daily_actions = (int) $data['daily_actions'];
                    $settings->save();

                    activity('security')->causedBy(Auth::user())->event('api limit changed')
                        ->withProperties(['from' => $from, 'to' => $settings->daily_actions])->log('Plafond quotidien de l\'API modifié');
                    Notification::make()->success()->title(__('api.daily_limit.done'))->send();
                }),
            Action::make('createToken')
                ->label(__('api.create.action'))
                ->icon(Heroicon::OutlinedKey)
                ->modalHeading(__('api.create.action'))
                ->modalSubmitActionLabel(__('api.create.submit'))
                ->schema([
                    TextInput::make('name')->label(__('api.create.name'))->helperText(__('api.create.name_help'))
                        ->required()->maxLength(100)->regex(PlainText::LINE),
                    CheckboxList::make('abilities')->label(__('api.create.abilities'))
                        ->options(ApiAbility::class)->default([ApiAbility::Companies])->required()
                        ->descriptions(ApiAbility::descriptions()),
                    Select::make('days')->label(__('api.create.expiry'))
                        ->options(array_combine(self::DURATIONS, array_map(fn (int $days): string => __('api.create.days', ['count' => $days]), self::DURATIONS)))
                        ->default(ApiTokens::DEFAULT_DAYS)->selectablePlaceholder(false)->required(),
                    Textarea::make('allowed_ips')->label(__('api.create.ips'))->helperText(__('api.create.ips_help'))
                        ->rows(3)->maxLength(1000)
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            foreach (self::addresses($value) as $range) {
                                if (! ApiTokens::isRange($range)) {
                                    $fail(__('api.create.invalid_ip'));

                                    return;
                                }
                            }
                        }),
                    PasswordConfirmation::field(),
                ])
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (array $data, ApiTokens $tokens): void {
                    /** @var User $user */
                    $user = Auth::user();

                    $this->newToken = $tokens->issue(
                        $user,
                        $data['name'],
                        array_values(array_map(
                            fn (mixed $value): ApiAbility => $value instanceof ApiAbility ? $value : ApiAbility::from($value),
                            $data['abilities'],
                        )),
                        (int) $data['days'],
                        self::addresses($data['allowed_ips'] ?? null),
                    )->plainText;
                }),
        ];
    }

    public function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label(__('api.revoke.action'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->link()
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('api.revoke.modal_description'))
            ->authorize(fn (): bool => static::canAccess())
            ->action(function (array $arguments, ApiTokens $tokens): void {
                $token = ApiToken::query()->find((int) ($arguments['token'] ?? 0));

                if ($token === null) {
                    return;
                }

                /** @var User $user */
                $user = Auth::user();
                $tokens->revoke($token, $user);

                Notification::make()->success()->title(__('api.revoke.done'))->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $tokens = app(ApiTokens::class);

        return [
            'enabled' => app(ApiSettings::class)->enabled,
            'dailyActions' => app(ApiSettings::class)->daily_actions,
            'shareAll' => app(ApiSettings::class)->share_all,
            'baseUrl' => url('/api/v1'),
            'tokens' => ApiToken::query()->with('creator')->orderByDesc('id')->get()
                ->map(fn (ApiToken $token): array => [
                    'model' => $token,
                    'status' => $tokens->status($token),
                    'abilities' => implode(', ', $token->abilities),
                ])->all(),
        ];
    }

    private function setShareAll(bool $shareAll): void
    {
        /** @var User $user */
        $user = Auth::user();
        app(ApiShareAll::class)->set($shareAll, $user);

        Notification::make()->success()->title(__($shareAll ? 'api.share_all.done' : 'api.share_clients.done'))->send();
    }

    private function setEnabled(bool $enabled): void
    {
        $settings = app(ApiSettings::class);
        $settings->enabled = $enabled;
        $settings->save();

        activity('security')
            ->causedBy(Auth::user())
            ->event($enabled ? 'api enabled' : 'api disabled')
            ->log($enabled ? 'API activée' : 'API désactivée');

        Notification::make()->success()->title(__($enabled ? 'api.enable.done' : 'api.disable.done'))->send();
    }

    /**
     * One address or range per line, commas and spaces accepted too.
     *
     * @return list<string>
     */
    private static function addresses(mixed $value): array
    {
        return is_string($value) ? (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
    }
}
