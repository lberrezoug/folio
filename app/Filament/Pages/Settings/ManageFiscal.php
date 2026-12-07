<?php

namespace App\Filament\Pages\Settings;

use App\Settings\FiscalSettings;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Tax deadlines reminded on the dashboard (IFU, CASNOS). The dates
 * are entered here; the application knows none of them.
 */
class ManageFiscal extends OwnerSettingsPage
{
    protected static string $settings = FiscalSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-calendar';

    protected static ?int $navigationSort = 6;

    public static function getNavigationLabel(): string
    {
        return __('settings.fiscal.title');
    }

    public function getTitle(): string
    {
        return __('settings.fiscal.title');
    }

    public function form(Schema $schema): Schema
    {
        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = ucfirst(CarbonImmutable::create(2000, $month, 1)->locale(app()->getLocale())->translatedFormat('F'));
        }

        return $schema->components([
            Section::make(__('settings.fiscal.section'))
                ->description(__('settings.fiscal.section_help'))
                ->schema([
                    Repeater::make('deadlines')->label(__('settings.fiscal.title'))->hiddenLabel()
                        ->schema([
                            TextInput::make('label')->label(__('settings.fiscal.label'))->required()->maxLength(120),
                            TextInput::make('day')->label(__('settings.fiscal.day'))->required()->integer()->minValue(1)->maxValue(31),
                            Select::make('month')->label(__('settings.fiscal.month'))->required()->options($months),
                            TextInput::make('notice_days')->label(__('settings.fiscal.notice'))->required()->integer()->minValue(0)->maxValue(365)->suffix(__('common.days')),
                        ])
                        ->columns(4)->addActionLabel(__('settings.fiscal.add'))->defaultItems(0),
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $rows = is_array($data['deadlines'] ?? null) ? $data['deadlines'] : [];

        $data['deadlines'] = array_values(array_map(fn (array $row): array => [
            'label' => (string) $row['label'],
            'day' => (int) $row['day'],
            'month' => (int) $row['month'],
            'notice_days' => (int) $row['notice_days'],
        ], $rows));

        return $data;
    }
}
