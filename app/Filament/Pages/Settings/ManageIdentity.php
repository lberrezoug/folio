<?php

namespace App\Filament\Pages\Settings;

use App\Enums\DocumentTheme;
use App\Filament\Forms\Components\GuardedFileUpload;
use App\Settings\IdentitySettings;
use App\Support\Activities\ActivityCatalog;
use App\Support\Branding\StampImage;
use App\Support\Branding\SvgSanitizer;
use App\Support\PlainText;
use BackedEnum;
use Closure;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ManageIdentity extends OwnerSettingsPage
{
    private const LOGO_TYPES = ['image/png', 'image/jpeg', SvgSanitizer::MIME];

    protected static string $settings = IdentitySettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-id-card';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('settings.identity.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.identity.title');
    }

    /**
     * A replaced or removed logo is deleted from the private disk.
     */
    protected function afterSave(): void
    {
        $previous = [
            'logo_path' => $this->settingsBeforeSave['logo_path'] ?? null,
            'logo_dark_path' => $this->settingsBeforeSave['logo_dark_path'] ?? null,
            'favicon_path' => $this->settingsBeforeSave['favicon_path'] ?? null,
            'stamp_path' => $this->settingsBeforeSave['stamp_path'] ?? null,
        ];

        parent::afterSave();

        foreach ($previous as $property => $path) {
            if (is_string($path) && $path !== app(IdentitySettings::class)->{$property}) {
                Storage::disk('local')->delete($path);
            }
        }

        $this->sanitizeSvgLogos();
        $this->cleanStamp();
    }

    /**
     * The stamp image is written again as a clean PNG. If it is not a usable PNG, the file is
     * deleted and the setting cleared. A stamp without transparency is kept, with a warning.
     */
    private function cleanStamp(): void
    {
        $identity = app(IdentitySettings::class);
        $disk = Storage::disk('local');
        $path = $identity->stamp_path;

        if (! is_string($path) || $path === '') {
            return;
        }

        $bytes = $disk->exists($path) ? (string) $disk->get($path) : '';
        $clean = $bytes === '' ? null : StampImage::clean($bytes);

        if ($clean === null) {
            $disk->delete($path);
            $identity->stamp_path = null;
            $identity->save();
            $this->fillForm();
            Notification::make()->danger()->title(__('settings.identity.stamp_rejected'))
                ->body(__('settings.identity.stamp_rejected_body'))->send();

            return;
        }

        $disk->put($path, $clean);

        if (! StampImage::hasTransparency($clean)) {
            Notification::make()->warning()->title(__('settings.identity.stamp_opaque'))
                ->body(__('settings.identity.stamp_opaque_body'))->send();
        }
    }

    /**
     * An SVG logo is replaced on disk by its sanitized version. If nothing usable
     * remains, the file is deleted and the setting cleared.
     */
    private function sanitizeSvgLogos(): void
    {
        $identity = app(IdentitySettings::class);
        $disk = Storage::disk('local');
        $rejected = false;

        foreach (['logo_path', 'logo_dark_path', 'favicon_path'] as $property) {
            $path = $identity->{$property};

            if (! is_string($path) || ! $disk->exists($path) || ! SvgSanitizer::looksLikeSvg($path, $disk->mimeType($path) ?: null)) {
                continue;
            }

            $clean = SvgSanitizer::clean((string) $disk->get($path));

            if ($clean !== null) {
                $disk->put($path, $clean);

                continue;
            }

            $disk->delete($path);
            $identity->{$property} = null;
            $rejected = true;
        }

        if ($rejected) {
            $identity->save();
            $this->fillForm();
            Notification::make()->danger()->title(__('settings.identity.svg_rejected'))
                ->body(__('settings.identity.svg_rejected_body'))->send();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Two balanced columns: who you are and what you do (identity, activities), then
                // registration, bank and the appearance of documents.
                Grid::make(['default' => 1, 'lg' => 2])->schema([
                    Group::make([
                        Section::make(__('settings.identity.section'))
                            ->columns(2)
                            ->schema([
                                TextInput::make('first_name')->label(__('settings.identity.first_name'))->maxLength(100),
                                TextInput::make('last_name')->label(__('common.name'))->maxLength(100),
                                TextInput::make('display_name')->label(__('settings.identity.display_name'))
                                    ->helperText(__('settings.identity.display_name_help'))
                                    ->maxLength(100)->regex(PlainText::LINE)->columnSpanFull(),
                                TextInput::make('activity')->label(__('settings.identity.activity'))
                                    ->helperText(__('settings.identity.activity_help'))->maxLength(255)->columnSpanFull(),
                                Textarea::make('address')->label(__('settings.mail.address'))->rows(3)->maxLength(500)->columnSpanFull(),
                                TextInput::make('phone')->label(__('settings.identity.phone'))->tel()->maxLength(30),
                                TextInput::make('email')->label(__('settings.identity.email'))->email()->maxLength(255),
                                TextInput::make('website')->label(__('settings.identity.website'))->url()->maxLength(255),
                            ]),
                        Section::make(__('settings.identity.activities'))
                            ->description(__('settings.identity.activities_help'))
                            ->schema([
                                // About 1560 activities: searched on the server, never sent to the page as a whole.
                                Select::make('main_activity')->label(__('settings.identity.main_activity'))
                                    ->getSearchResultsUsing(fn (?string $search): array => ActivityCatalog::search($search))
                                    ->getOptionLabelUsing(fn (?string $value): ?string => ActivityCatalog::optionLabel($value))
                                    ->searchable()
                                    ->searchPrompt(__('settings.identity.activity_search'))
                                    ->in(ActivityCatalog::codes())
                                    ->live(),
                                Select::make('secondary_activities')->label(__('settings.identity.secondary_activities'))
                                    ->helperText(__('settings.identity.secondary_activities_help', ['max' => ActivityCatalog::MAX_SECONDARY]))
                                    ->getSearchResultsUsing(fn (?string $search): array => ActivityCatalog::search($search))
                                    ->getOptionLabelsUsing(fn (array $values): array => array_filter(array_combine($values, array_map(ActivityCatalog::optionLabel(...), $values))))
                                    ->multiple()
                                    ->searchable()
                                    ->searchPrompt(__('settings.identity.activity_search'))
                                    ->maxItems(ActivityCatalog::MAX_SECONDARY)
                                    ->rules([
                                        'array',
                                        'max:'.ActivityCatalog::MAX_SECONDARY,
                                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                            if (is_array($value) && in_array($get('main_activity'), $value, true)) {
                                                $fail(__('settings.identity.secondary_not_main'));
                                            }
                                        },
                                    ])
                                    ->nestedRecursiveRules([Rule::in(ActivityCatalog::codes())]),
                            ]),
                    ]),
                    Group::make([
                        Section::make(__('settings.identity.registration'))
                            ->description(__('settings.identity.registration_help'))
                            ->columns(2)
                            ->schema([
                                TextInput::make('ae_card_number')->label(__('settings.identity.ae_card'))->maxLength(50),
                                TextInput::make('nif')->label('NIF')
                                    ->regex('/^\d{15,20}$/')
                                    ->validationMessages(['regex' => __('settings.identity.nif_format')]),
                                TextInput::make('bank_name')->label(__('settings.identity.bank'))->maxLength(100),
                                TextInput::make('rib')->label('RIB')
                                    ->regex('/^\d{20}$/')
                                    ->validationMessages(['regex' => __('settings.identity.rib_format')]),
                            ]),
                        Section::make(__('settings.identity.documents_appearance'))
                            ->columns(2)
                            ->schema([
                                GuardedFileUpload::make('logo_path')
                                    ->savedPaths(fn (): ?string => app(IdentitySettings::class)->logo_path)
                                    ->label(__('settings.identity.logo'))
                                    ->helperText(__('settings.identity.logo_help'))
                                    ->acceptedFileTypes(self::LOGO_TYPES)
                                    ->maxSize(2048)
                                    ->disk('local')
                                    ->directory('branding')
                                    ->visibility('private')
                                    ->getUploadedFileNameForStorageUsing(
                                        fn (TemporaryUploadedFile $file): string => Str::uuid().'.'.($file->guessExtension() ?? 'png'),
                                    ),
                                GuardedFileUpload::make('logo_dark_path')
                                    ->savedPaths(fn (): ?string => app(IdentitySettings::class)->logo_dark_path)
                                    ->label(__('settings.identity.logo_dark'))
                                    ->helperText(__('settings.identity.logo_dark_help'))
                                    ->acceptedFileTypes(self::LOGO_TYPES)
                                    ->maxSize(2048)
                                    ->disk('local')
                                    ->directory('branding')
                                    ->visibility('private')
                                    ->getUploadedFileNameForStorageUsing(
                                        fn (TemporaryUploadedFile $file): string => Str::uuid().'.'.($file->guessExtension() ?? 'png'),
                                    ),
                                GuardedFileUpload::make('stamp_path')
                                    ->savedPaths(fn (): ?string => app(IdentitySettings::class)->stamp_path)
                                    ->label(__('settings.identity.stamp'))
                                    ->helperText(__('settings.identity.stamp_help'))
                                    ->acceptedFileTypes(['image/png'])
                                    ->maxSize(2048)
                                    ->disk('local')
                                    ->directory('branding')
                                    ->visibility('private')
                                    ->getUploadedFileNameForStorageUsing(
                                        fn (TemporaryUploadedFile $file): string => Str::uuid().'.png',
                                    )
                                    ->columnSpanFull(),
                                GuardedFileUpload::make('favicon_path')
                                    ->savedPaths(fn (): ?string => app(IdentitySettings::class)->favicon_path)
                                    ->label(__('branding.favicon.label'))
                                    ->helperText(__('branding.favicon.help'))
                                    ->acceptedFileTypes(self::LOGO_TYPES)
                                    ->maxSize(512)
                                    ->disk('local')
                                    ->directory('branding')
                                    ->visibility('private')
                                    ->getUploadedFileNameForStorageUsing(
                                        fn (TemporaryUploadedFile $file): string => Str::uuid().'.'.($file->guessExtension() ?? 'png'),
                                    )
                                    ->columnSpanFull(),
                                ColorPicker::make('primary_color')->label(__('settings.identity.primary_color'))->hex()->required(),
                                ColorPicker::make('accent_color')->label(__('settings.identity.accent_color'))
                                    ->helperText(__('settings.identity.accent_help'))
                                    ->hex()->required(),
                                Select::make('document_theme')->label(__('settings.identity.document_theme'))
                                    // Value => label array: a Select fed by the enum would return the instance, not the string.
                                    ->options(collect(DocumentTheme::cases())->mapWithKeys(
                                        fn (DocumentTheme $theme): array => [$theme->value => $theme->getLabel()],
                                    )->all())
                                    ->required()
                                    ->selectablePlaceholder(false),
                                Textarea::make('footer_text')->label(__('settings.identity.footer'))
                                    ->helperText(__('settings.identity.footer_help'))
                                    ->rows(2)->maxLength(200),
                                Textarea::make('legal_mentions')->label(__('settings.identity.legal'))
                                    ->helperText(__('settings.identity.legal_help'))
                                    ->rows(3)->maxLength(500)->columnSpanFull(),
                            ]),
                    ]),
                ])->columnSpanFull(),
            ]);
    }
}
