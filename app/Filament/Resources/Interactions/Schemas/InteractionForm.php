<?php

namespace App\Filament\Resources\Interactions\Schemas;

use App\Enums\InteractionType;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Support\Crm\MeetingMinutesData;
use App\Support\PlainText;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class InteractionForm
{
    /**
     * @param  Company|null  $company  limits the choice to this company's contacts (company page).
     */
    public static function configure(Schema $schema, ?Company $company = null): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Select::make('contact_id')->label(__('interactions.fields.contact'))
                    ->relationship(
                        'contact',
                        'last_name',
                        fn (Builder $query) => $query->with('company')
                            ->when($company, fn (Builder $query) => $query->where('company_id', $company?->getKey())),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Contact $record): string => $company
                        ? $record->full_name
                        : $record->full_name.' — '.$record->company->legal_name)
                    ->searchable(['first_name', 'last_name'])
                    ->preload()
                    ->required(),
                DateTimePicker::make('occurred_at')->label(__('interactions.fields.date'))->required()->default(now()),
                Select::make('type')->label(__('interactions.fields.type'))->options(InteractionType::class)->required()->live()
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        // The minutes still filled in only go with a meeting or a visit.
                        $minutes = MeetingMinutesData::normalize(is_array($get('minutes')) ? $get('minutes') : null);

                        if ($minutes !== null && ! in_array($value, [InteractionType::Meeting->value, InteractionType::Visit->value], true)) {
                            $fail(__('interactions.minutes.only_meeting'));
                        }
                    }),
                Textarea::make('summary')->label(__('interactions.fields.summary'))
                    ->helperText(__('interactions.helpers.encrypted'))
                    ->required()->rows(5)->maxLength(10000)
                    ->columnSpanFull(),
                self::minutesSection(),
            ]);
    }

    /**
     * Structured minutes of a meeting or a visit: the PDF and the e-mail to the contact are built from them.
     */
    private static function minutesSection(): Section
    {
        $label = fn (string $key): string => __('interactions.minutes.fields.'.$key);

        return Section::make(__('interactions.minutes.section'))
            ->description(__('interactions.minutes.description'))
            ->collapsed(fn (?Interaction $record): bool => $record?->minutes === null)
            ->columnSpanFull()
            ->columns(2)
            ->visible(fn (Get $get, ?Interaction $record): bool => $record?->minutes !== null
                || in_array($get('type'), [InteractionType::Meeting, InteractionType::Meeting->value, InteractionType::Visit, InteractionType::Visit->value], true))
            ->schema([
                Textarea::make('minutes.context')->label($label('context'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT),
                Textarea::make('minutes.need')->label($label('need'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT),
                Textarea::make('minutes.goal')->label($label('goal'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT),
                Textarea::make('minutes.constraints')->label($label('constraints'))->rows(3)->maxLength(2000)->regex(PlainText::TEXT),
                Textarea::make('minutes.next_step')->label($label('next_step'))->rows(2)->maxLength(2000)->regex(PlainText::TEXT)->columnSpanFull(),
                Repeater::make('minutes.participants')->label($label('participants'))
                    ->schema([
                        TextInput::make('name')->label(__('interactions.minutes.participant_name'))->required()->maxLength(150)->regex(PlainText::LINE),
                        TextInput::make('role')->label(__('interactions.minutes.participant_role'))->maxLength(150)->regex(PlainText::LINE),
                    ])
                    ->columns(2)->defaultItems(0)->maxItems(20)->addActionLabel(__('interactions.minutes.add_participant'))->columnSpanFull(),
                Repeater::make('minutes.decisions')->label($label('decisions'))
                    ->schema([
                        TextInput::make('text')->label(__('interactions.minutes.decision'))->required()->maxLength(500)->regex(PlainText::LINE),
                    ])
                    ->defaultItems(0)->maxItems(20)->addActionLabel(__('interactions.minutes.add_decision'))->columnSpanFull(),
                Repeater::make('minutes.actions')->label($label('actions'))
                    ->schema([
                        TextInput::make('what')->label(__('interactions.minutes.action_what'))->required()->maxLength(300)->regex(PlainText::LINE)->columnSpanFull(),
                        TextInput::make('owner')->label(__('interactions.minutes.action_owner'))->maxLength(150)->regex(PlainText::LINE),
                        DatePicker::make('due_on')->label(__('interactions.minutes.action_due')),
                    ])
                    ->columns(2)->defaultItems(0)->maxItems(20)->addActionLabel(__('interactions.minutes.add_action'))->columnSpanFull(),
            ]);
    }
}
