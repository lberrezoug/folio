<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\PasswordConfirmation;
use App\Settings\ComplianceSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Retention periods (law 18-07). The password is requested again: shortening
 * the period would suddenly flag prospects to anonymize.
 */
class ManageCompliance extends OwnerSettingsPage
{
    protected static string $settings = ComplianceSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-clock';

    protected static ?int $navigationSort = 89;

    public static function getNavigationLabel(): string
    {
        return __('settings.compliance.title');
    }

    public function getTitle(): string
    {
        return __('settings.compliance.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('settings.compliance.prospects'))
                    ->description(__('settings.compliance.prospects_help'))
                    ->schema([
                        TextInput::make('prospect_retention_months')->label(__('settings.compliance.retention'))
                            ->required()->integer()->minValue(1)->maxValue(120)->suffix(__('common.months')),
                    ]),
                Section::make(__('common.confirmation'))
                    ->schema([PasswordConfirmation::field()]),
            ]);
    }
}
