<?php

namespace App\Filament\Resources\Interactions\Tables;

use App\Actions\Crm\SendMeetingMinutes;
use App\Enums\InteractionType;
use App\Exceptions\MeetingMinutesException;
use App\Exceptions\TemplateRenderException;
use App\Models\Interaction;
use App\Pdf\MeetingMinutesPdf;
use App\Support\PlainText;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The summary is encrypted: displayed truncated, with no search possible.
 */
class InteractionsTable
{
    public static function configure(Table $table, bool $withCompany = true): Table
    {
        return $table
            ->emptyStateHeading(__('interactions.table.empty_heading'))
            ->emptyStateDescription(__('interactions.table.empty_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['contact', 'company']))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label(__('interactions.fields.date'))->dateTime()->sortable(),
                TextColumn::make('type')->label(__('interactions.fields.type'))->badge(),
                TextColumn::make('contact.last_name')->label(__('interactions.fields.contact'))
                    ->formatStateUsing(fn ($record): string => $record->contact->full_name)
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('company.legal_name')->label(__('interactions.fields.company'))
                    ->searchable()->visible($withCompany),
                TextColumn::make('summary')->label(__('interactions.fields.summary'))->limit(80)->wrap(),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('interactions.fields.type'))->options(InteractionType::class),
            ])
            ->recordActions([
                self::minutesPdfAction(),
                self::sendMinutesAction(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    private static function minutesPdfAction(): Action
    {
        return Action::make('minutesPdf')
            ->label(__('interactions.minutes.pdf'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('view')
            ->visible(fn (Interaction $record): bool => $record->minutes !== null)
            ->action(function (Interaction $record, Action $action): ?StreamedResponse {
                try {
                    $pdf = app(MeetingMinutesPdf::class);
                    $content = $pdf->render($record);
                } catch (MeetingMinutesException|TemplateRenderException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();

                    return null;
                }

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $pdf->filename($record), ['Content-Type' => 'application/pdf']);
            });
    }

    private static function sendMinutesAction(): Action
    {
        return Action::make('sendMinutes')
            ->label(__('interactions.minutes.send.label'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->authorize('update')
            ->visible(fn (Interaction $record): bool => $record->minutes !== null)
            ->modalHeading(__('interactions.minutes.send.heading'))
            ->modalDescription(__('interactions.minutes.send.description'))
            ->modalSubmitActionLabel(__('interactions.minutes.send.submit'))
            ->fillForm(function (Interaction $record): array {
                try {
                    return app(SendMeetingMinutes::class)->defaults($record);
                } catch (MeetingMinutesException|TemplateRenderException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return ['to' => $record->contact->email, 'subject' => '', 'body' => ''];
                }
            })
            ->schema([
                TextInput::make('to')->label(__('interactions.minutes.send.to'))->email()->required(),
                TextInput::make('subject')->label(__('interactions.minutes.send.subject'))->required()->maxLength(200)->regex(PlainText::LINE),
                Textarea::make('body')->label(__('interactions.minutes.send.body'))->required()->rows(14)->maxLength(20000),
            ])
            ->action(function (Interaction $record, Action $action, array $data): void {
                try {
                    app(SendMeetingMinutes::class)->handle($record, $data['to'], $data['subject'], $data['body']);
                } catch (MeetingMinutesException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('interactions.minutes.send.sent'))->send();
            });
    }
}
