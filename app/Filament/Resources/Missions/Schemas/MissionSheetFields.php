<?php

namespace App\Filament\Resources\Missions\Schemas;

use App\Enums\MissionSheetKind;
use App\Support\PlainText;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;

/**
 * Form fields of each kind of mission sheet. Names and limits follow App\Support\Missions\SheetData,
 * which stays the final guard when the model is saved.
 */
final class MissionSheetFields
{
    /**
     * Kinds that have a form (the others are added with their screens).
     *
     * @return list<MissionSheetKind>
     */
    public static function supported(): array
    {
        return [MissionSheetKind::Kickoff, MissionSheetKind::Delivery, MissionSheetKind::Closing];
    }

    /**
     * @return list<Component>
     */
    public static function for(MissionSheetKind $kind): array
    {
        return match ($kind) {
            MissionSheetKind::Kickoff => self::kickoff(),
            MissionSheetKind::Delivery => self::delivery(),
            MissionSheetKind::Closing => self::closing(),
        };
    }

    /**
     * @return list<Component>
     */
    private static function kickoff(): array
    {
        $label = fn (string $key): string => __('missions.sheets.fields.kickoff.'.$key);

        return [
            TextInput::make('data.main_contact')->label($label('main_contact'))->maxLength(255)->regex(PlainText::LINE),
            TextInput::make('data.decision_maker')->label($label('decision_maker'))->maxLength(255)->regex(PlainText::LINE),
            TextInput::make('data.operational_contact')->label($label('operational_contact'))->maxLength(255)->regex(PlainText::LINE),
            TextInput::make('data.weekly_update')->label($label('weekly_update'))->maxLength(120)->regex(PlainText::LINE),
            Textarea::make('data.access_provided')->label($label('access_provided'))->rows(3)->maxLength(1000)->regex(PlainText::TEXT)->columnSpanFull(),
            DatePicker::make('data.start_date')->label($label('start_date')),
            DatePicker::make('data.planned_delivery_date')->label($label('planned_delivery_date'))->afterOrEqual('data.start_date')
                ->validationMessages(['after_or_equal' => __('missions.sheets.delivery_after_start')]),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function delivery(): array
    {
        $label = fn (string $key): string => __('missions.sheets.fields.delivery.'.$key);

        return [
            DatePicker::make('data.delivered_on')->label($label('delivered_on'))->default(today()->toDateString()),
            TextInput::make('data.recipient')->label($label('recipient'))->maxLength(255)->regex(PlainText::LINE),
            Repeater::make('data.deliverables')->label($label('deliverables'))
                ->schema([
                    TextInput::make('label')->label(__('missions.sheets.deliverable_label'))->required()->maxLength(200)->regex(PlainText::LINE),
                    TextInput::make('quantity')->label(__('missions.sheets.deliverable_quantity'))->maxLength(30)->regex(PlainText::LINE),
                ])
                ->columns(2)
                ->minItems(1)
                ->maxItems(50)
                ->required()
                ->addActionLabel(__('missions.sheets.add_deliverable'))
                ->columnSpanFull(),
            DatePicker::make('data.review_on')->label($label('review_on')),
            TextInput::make('data.acceptance_days')->label($label('acceptance_days'))->integer()->minValue(1)->maxValue(30)->default(5)
                ->dehydrateStateUsing(fn (mixed $state): ?int => filled($state) ? (int) $state : null),
            Textarea::make('data.notes')->label($label('notes'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT)->columnSpanFull(),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function closing(): array
    {
        $label = fn (string $key): string => __('missions.sheets.fields.closing.'.$key);

        return [
            DatePicker::make('data.closed_on')->label($label('closed_on'))->default(today()->toDateString())->columnSpanFull(),
            Toggle::make('data.access_revoked')->label($label('access_revoked')),
            Toggle::make('data.data_deleted')->label($label('data_deleted')),
            Toggle::make('data.documents_handed')->label($label('documents_handed')),
            Toggle::make('data.review_held')->label($label('review_held')),
            Toggle::make('data.followup_sent')->label($label('followup_sent')),
            Textarea::make('data.followup_notes')->label($label('followup_notes'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT)->columnSpanFull(),
            Textarea::make('data.remarks')->label($label('remarks'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT)->columnSpanFull(),
        ];
    }
}
