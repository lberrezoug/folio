<?php

namespace App\Filament\Pages\Settings;

use App\Settings\TaxSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Amounts remain strings end to end (no numeric() field,
 * which could convert them to float in the browser).
 */
class ManageTax extends OwnerSettingsPage
{
    protected static string $settings = TaxSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-scale';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('settings.tax.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.tax.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('settings.tax.regime'))
                    ->columns(3)
                    ->schema([
                        TextInput::make('annual_revenue_ceiling')->label(__('settings.tax.ceiling'))
                            ->required()->inputMode('decimal')->rules(['numeric', 'decimal:0,2', 'gt:0'])->suffix('DA'),
                        TextInput::make('ifu_rate')->label(__('settings.tax.ifu_rate'))
                            ->required()->inputMode('decimal')->rules(['numeric', 'decimal:0,3', 'gt:0', 'max:100'])->suffix('%'),
                        TextInput::make('ifu_minimum')->label(__('settings.tax.ifu_minimum'))
                            ->required()->inputMode('decimal')->rules(['numeric', 'decimal:0,2', 'gte:0'])->suffix('DA'),
                    ]),
            ]);
    }
}
