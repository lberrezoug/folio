<?php

namespace App\Filament\Resources\Missions\Actions;

use App\Actions\Missions\SendWeeklyProgress;
use App\Exceptions\MissionException;
use App\Exceptions\TemplateRenderException;
use App\Models\Mission;
use App\Models\Template;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Mission page actions, authorized by MissionPolicy (hidden from the accountant).
 */
class MissionActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::weeklyProgress()];
    }

    public static function weeklyProgress(): Action
    {
        return Action::make('weeklyProgress')
            ->label(__('missions.weekly_progress.label'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->authorize('update')
            ->modalHeading(__('missions.weekly_progress.heading'))
            ->modalDescription(fn (Mission $record): string => trim(__('missions.weekly_progress.description').' '
                .Template::missingLanguageWarning(['avancement-hebdo'], $record->documentLocale())))
            ->modalSubmitActionLabel(__('missions.weekly_progress.submit'))
            ->fillForm(function (Mission $record): array {
                try {
                    return app(SendWeeklyProgress::class)->defaults($record);
                } catch (TemplateRenderException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return ['to' => $record->contact?->email, 'subject' => '', 'body' => ''];
                }
            })
            ->schema([
                TextInput::make('to')->label(__('missions.fields.recipient'))->email()->required(),
                TextInput::make('subject')->label(__('missions.fields.subject'))->required()->maxLength(200),
                Textarea::make('body')->label(__('missions.fields.text'))->required()->rows(14),
            ])
            ->action(function (Mission $record, Action $action, array $data): void {
                try {
                    app(SendWeeklyProgress::class)->handle($record, $data['to'], $data['subject'], $data['body']);
                } catch (MissionException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('missions.weekly_progress.sent'))->send();
            });
    }
}
