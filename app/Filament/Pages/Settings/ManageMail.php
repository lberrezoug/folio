<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\PasswordConfirmation;
use App\Mail\MailSettingsTestMessage;
use App\Models\User;
use App\Settings\MailSettings;
use App\Support\Mail\MailSettingsApplier;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * SMTP account used for quotes, invoices and reminders. The password is stored
 * encrypted, never sent back to the browser, and kept when the field is left empty.
 */
class ManageMail extends OwnerSettingsPage
{
    protected static string $settings = MailSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-mail';

    protected static ?int $navigationSort = 7;

    public static function getNavigationLabel(): string
    {
        return __('settings.mail.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.mail.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('settings.mail.smtp'))
                ->description(__('settings.mail.smtp_help'))
                ->schema([
                    TextInput::make('host')->label(__('settings.mail.host'))->required()->maxLength(255)
                        ->regex('/^[A-Za-z0-9.-]+$/D')->placeholder('mail.example.dz'),
                    TextInput::make('port')->label(__('settings.mail.port'))->required()->integer()->minValue(1)->maxValue(65535),
                    Select::make('encryption')->label(__('settings.mail.encryption'))->required()->native(false)
                        ->options(['tls' => 'STARTTLS (port 587)', 'ssl' => 'SSL/TLS (port 465)']),
                    TextInput::make('username')->label(__('settings.mail.username'))->maxLength(255)->autocomplete('off'),
                    TextInput::make('password')->label(__('common.password'))->password()->revealable(false)
                        ->maxLength(255)->autocomplete('new-password')
                        ->helperText(__('settings.mail.password_help')),
                ])->columns(2),
            Section::make(__('settings.mail.sender'))
                ->schema([
                    TextInput::make('from_address')->label(__('settings.mail.address'))->required()->email()->maxLength(255),
                    TextInput::make('from_name')->label(__('settings.mail.display_name'))->maxLength(100)->regex('/^[^\r\n]*$/D')->placeholder(config('app.name')),
                ])->columns(2),
            Section::make(__('common.confirmation'))
                ->schema([PasswordConfirmation::field()]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Never send the stored password to the browser.
        $data['password'] = null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (blank($data['password'] ?? null)) {
            $data['password'] = app(MailSettings::class)->password;
        }

        $data['port'] = (int) $data['port'];

        return $data;
    }

    protected function afterSave(): void
    {
        parent::afterSave();

        // Queue workers built their mailer with the previous account: restart them.
        Artisan::call('queue:restart');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTest')
                ->label(__('settings.mail.send_test'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->visible(fn (): bool => app(MailSettings::class)->isConfigured())
                ->action(function (): void {
                    $user = Auth::user();

                    if (! $user instanceof User) {
                        return;
                    }

                    app(MailSettingsApplier::class)->apply();

                    try {
                        Mail::to($user->email)->send(new MailSettingsTestMessage);
                    } catch (Throwable $exception) {
                        Notification::make()->danger()->title(__('settings.mail.send_failed'))
                            ->body(mb_strimwidth($exception->getMessage(), 0, 300, '…'))->persistent()->send();

                        return;
                    }

                    Notification::make()->success()->title(__('settings.mail.test_sent'))
                        ->body(__('settings.mail.test_sent_body', ['email' => $user->email]))->send();
                }),
        ];
    }
}
