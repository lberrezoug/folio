<?php

namespace App\Filament\Pages\Settings;

use App\Enums\DunningChannel;
use App\Enums\TemplateType;
use App\Models\Template;
use App\Settings\DunningSettings;
use BackedEnum;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Dunning schedule: after how many days overdue which template is
 * proposed as a draft. Nothing is sent without approval.
 */
class ManageDunning extends OwnerSettingsPage
{
    protected static string $settings = DunningSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-bell';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('settings.dunning.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.dunning.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('settings.dunning.steps'))
                ->description(__('settings.dunning.steps_help'))
                ->schema([
                    Repeater::make('steps')->label(__('settings.dunning.steps_label'))->hiddenLabel()
                        ->schema([
                            TextInput::make('days')->label(__('settings.dunning.days_late'))->required()->integer()->minValue(1)->maxValue(365)
                                ->distinct()->suffix(__('common.days')),
                            Select::make('template_key')->label(__('settings.dunning.template'))->required()
                                ->options(fn (): array => Template::query()->where('is_active', true)->orderBy('name')->pluck('name', 'key')->all()),
                            Select::make('channel')->label(__('settings.dunning.channel'))->required()->options(DunningChannel::class)
                                ->rules([
                                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                        $channel = $value instanceof BackedEnum ? $value->value : (string) $value;
                                        $template = Template::query()->where('key', (string) $get('template_key'))->first();

                                        if ($template === null) {
                                            return;
                                        }

                                        $expected = $channel === DunningChannel::Letter->value ? TemplateType::Document : TemplateType::Email;

                                        if ($template->type !== $expected) {
                                            $fail($expected === TemplateType::Document
                                                ? __('settings.dunning.letter_needs_document')
                                                : __('settings.dunning.email_needs_email'));
                                        }
                                    },
                                ]),
                        ])
                        ->columns(3)->addActionLabel(__('settings.dunning.add_step'))->defaultItems(0),
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $steps = is_array($data['steps'] ?? null) ? $data['steps'] : [];

        // A Select fed by an enum returns the instance, not its value.
        $data['steps'] = array_values(array_map(fn (array $step): array => [
            'days' => (int) $step['days'],
            'template_key' => (string) $step['template_key'],
            'channel' => $step['channel'] instanceof BackedEnum ? (string) $step['channel']->value : (string) $step['channel'],
        ], $steps));

        return $data;
    }
}
