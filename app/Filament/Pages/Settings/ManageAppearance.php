<?php

namespace App\Filament\Pages\Settings;

use App\Enums\AccentColor;
use App\Enums\InterfaceFont;
use App\Enums\InterfaceStyle;
use App\Settings\AppearanceSettings;
use BackedEnum;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

/**
 * Interface font, style and accent colour chosen by the owner for every user.
 */
class ManageAppearance extends OwnerSettingsPage
{
    protected static string $settings = AppearanceSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-type';

    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return __('appearance.navigation');
    }

    public function getTitle(): string
    {
        return __('appearance.title');
    }

    public function form(Schema $schema): Schema
    {
        $fonts = InterfaceFont::cases();

        return $schema
            ->components([
                Section::make(__('appearance.section'))
                    ->description(__('appearance.section_description'))
                    ->schema([
                        Radio::make('font')
                            ->label(__('appearance.font'))
                            ->required()
                            ->options(array_combine(
                                array_map(fn (InterfaceFont $font): string => $font->value, $fonts),
                                array_map(fn (InterfaceFont $font): string => $font->getLabel(), $fonts),
                            ))
                            ->descriptions(array_combine(
                                array_map(fn (InterfaceFont $font): string => $font->value, $fonts),
                                array_map(fn (InterfaceFont $font): string => $font->getDescription(), $fonts),
                            ))
                            ->rules([Rule::enum(InterfaceFont::class)]),
                    ]),
                Section::make(__('appearance.style_section'))
                    ->description(__('appearance.style_section_description'))
                    ->schema([
                        Radio::make('style')
                            ->label(__('appearance.style'))
                            ->required()
                            ->options(array_combine(
                                array_map(fn (InterfaceStyle $style): string => $style->value, InterfaceStyle::cases()),
                                array_map(fn (InterfaceStyle $style): string => $style->getLabel(), InterfaceStyle::cases()),
                            ))
                            ->descriptions(array_combine(
                                array_map(fn (InterfaceStyle $style): string => $style->value, InterfaceStyle::cases()),
                                array_map(fn (InterfaceStyle $style): string => $style->getDescription(), InterfaceStyle::cases()),
                            ))
                            ->rules([Rule::enum(InterfaceStyle::class)]),
                        Radio::make('accent')
                            ->label(__('appearance.accent'))
                            ->required()
                            ->inline()
                            ->options(array_combine(
                                array_map(fn (AccentColor $accent): string => $accent->value, AccentColor::cases()),
                                array_map(fn (AccentColor $accent): string => $accent->getLabel(), AccentColor::cases()),
                            ))
                            ->rules([Rule::enum(AccentColor::class)]),
                    ]),
            ]);
    }
}
