<?php

namespace App\Filament\Pages\Settings;

use App\Settings\MissionSettings;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Hours per day (timesheets, time-and-materials) and checklists copied into each
 * new mission; an existing mission keeps its own list.
 */
class ManageMissions extends OwnerSettingsPage
{
    protected static string $settings = MissionSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-briefcase';

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('settings.missions.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.missions.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('settings.missions.time'))->schema([
                TextInput::make('hours_per_day')->label(__('settings.missions.hours_per_day'))
                    ->required()->integer()->minValue(1)->maxValue(24)->suffix('h'),
            ]),
            Section::make(__('settings.missions.launch_checklist'))->schema([
                Repeater::make('launch_checklist')->hiddenLabel()
                    ->simple(TextInput::make('label')->label(__('settings.missions.item'))->required()->maxLength(255))
                    ->reorderable()->addActionLabel(__('settings.missions.add_item')),
            ]),
            Section::make(__('settings.missions.closing_checklist'))->schema([
                Repeater::make('closing_checklist')->hiddenLabel()
                    ->simple(TextInput::make('label')->label(__('settings.missions.item'))->required()->maxLength(255))
                    ->reorderable()->addActionLabel(__('settings.missions.add_item')),
            ]),
        ]);
    }

    /**
     * The simple Repeater may return uuid keys: keep a list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['launch_checklist', 'closing_checklist'] as $key) {
            $data[$key] = array_values($data[$key] ?? []);
        }

        return $data;
    }
}
