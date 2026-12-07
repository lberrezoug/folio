<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\PasswordConfirmation;
use App\Settings\InboundMailSettings;
use App\Settings\MailSettings;
use App\Support\Inbound\InboundMailbox;
use App\Support\Inbound\InboundMessageParser;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;

/**
 * IMAP mailbox read every 5 minutes for inbound requests. By default the SMTP
 * account (folio@) is reused. Own password encrypted, never sent back to the
 * browser, kept when the field is left empty.
 */
class ManageInboundMail extends OwnerSettingsPage
{
    protected static string $settings = InboundMailSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-inbox';

    protected static ?int $navigationSort = 8;

    public static function getNavigationLabel(): string
    {
        return __('settings.inbound.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.inbound.title');
    }

    public function form(Schema $schema): Schema
    {
        $smtpHost = app(MailSettings::class)->host;

        return $schema->components([
            Section::make(__('settings.inbound.polling'))
                ->description(__('settings.inbound.polling_help'))
                ->schema([
                    Toggle::make('enabled')->label(__('settings.inbound.enabled')),
                    Toggle::make('use_smtp_account')->label(__('settings.inbound.use_smtp'))->live(),
                ]),
            Section::make(__('settings.inbound.imap'))
                ->schema([
                    TextInput::make('host')->label(__('settings.mail.host'))->maxLength(255)->regex('/^[A-Za-z0-9.-]*$/D')
                        ->placeholder($smtpHost ?? 'mail.example.dz')
                        ->helperText(fn (Get $get): ?string => $get('use_smtp_account') ? __('settings.inbound.host_empty') : null)
                        ->required(fn (Get $get): bool => ! $get('use_smtp_account')),
                    TextInput::make('port')->label(__('settings.inbound.port'))->required()->integer()->minValue(1)->maxValue(65535)
                        ->helperText(__('settings.inbound.port_help')),
                    TextInput::make('username')->label(__('settings.mail.username'))->maxLength(255)->autocomplete('off')
                        ->hidden(fn (Get $get): bool => (bool) $get('use_smtp_account'))
                        ->required(fn (Get $get): bool => ! $get('use_smtp_account')),
                    TextInput::make('password')->label(__('common.password'))->password()->revealable(false)->maxLength(255)
                        ->autocomplete('new-password')->helperText(__('settings.mail.password_help'))
                        ->hidden(fn (Get $get): bool => (bool) $get('use_smtp_account')),
                    TextInput::make('folder')->label(__('settings.inbound.folder'))->required()->maxLength(100)->regex('/^[^\r\n]+$/D'),
                    TextInput::make('processed_folder')->label(__('settings.inbound.processed_folder'))->required()->maxLength(100)->regex('/^[^\r\n]+$/D'),
                ])->columns(2),
            Section::make(__('settings.inbound.forms'))
                ->description(__('settings.inbound.forms_help'))
                ->schema([
                    Repeater::make('form_sources')->hiddenLabel()->defaultItems(0)->addActionLabel(__('settings.inbound.add_form'))
                        ->schema([
                            TextInput::make('name')->label(__('common.name'))->required()->maxLength(100)->placeholder(__('settings.inbound.form_name_placeholder')),
                            TextInput::make('sender')->label(__('settings.inbound.form_sender'))->email()->maxLength(255),
                            TextInput::make('subject')->label(__('settings.inbound.form_subject'))->maxLength(150)->regex('/^[^\r\n]*$/D'),
                            Textarea::make('labels')->label(__('settings.inbound.form_labels'))->rows(3)->columnSpanFull()
                                ->placeholder(__('settings.inbound.form_labels_placeholder'))
                                ->helperText(__('settings.inbound.form_labels_help', ['fields' => implode(', ', InboundMessageParser::FIELDS)])),
                        ])->columns(3),
                ]),
            Section::make(__('common.confirmation'))->schema([PasswordConfirmation::field()]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['password'] = null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $current = app(InboundMailSettings::class);

        if (blank($data['password'] ?? null)) {
            $data['password'] = $current->password;
        }

        $data['username'] ??= $current->username;
        $data['host'] = blank($data['host'] ?? null) ? null : $data['host'];
        $data['port'] = (int) ($data['port'] ?? $current->port);
        $data['form_sources'] = array_values(array_map(fn (array $source): array => [
            'name' => (string) ($source['name'] ?? ''),
            'sender' => filled($source['sender'] ?? null) ? (string) $source['sender'] : null,
            'subject' => filled($source['subject'] ?? null) ? (string) $source['subject'] : null,
            'labels' => filled($source['labels'] ?? null) ? (string) $source['labels'] : null,
        ], is_array($data['form_sources'] ?? null) ? $data['form_sources'] : []));

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label(__('settings.inbound.test'))
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->visible(fn (): bool => app(InboundMailSettings::class)->isConfigured())
                ->action(function (): void {
                    try {
                        $status = app(InboundMailbox::class)->check();
                    } catch (Throwable $exception) {
                        Notification::make()->danger()->title(__('settings.inbound.test_failed'))
                            ->body(mb_strimwidth($exception->getMessage(), 0, 300, '…'))->persistent()->send();

                        return;
                    }

                    Notification::make()->success()->title($status)->send();
                }),
        ];
    }
}
