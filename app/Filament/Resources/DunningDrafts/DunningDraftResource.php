<?php

namespace App\Filament\Resources\DunningDrafts;

use App\Actions\Dunning\DismissDunning;
use App\Actions\Dunning\MarkDunningPosted;
use App\Actions\Dunning\SendDunning;
use App\Enums\DunningChannel;
use App\Enums\DunningDraftStatus;
use App\Exceptions\DunningException;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\DunningDrafts\Pages\ListDunningDrafts;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\DunningDraft;
use App\Pdf\DunningLetterPdf;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Reminders to approve": the drafts created overnight. Nothing goes out without the
 * owner's "Review and send" click.
 */
class DunningDraftResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = DunningDraft::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-bell';

    protected static ?int $navigationSort = 6;

    public static function getNavigationGroup(): ?string
    {
        return __('themes.sales');
    }

    public static function getModelLabel(): string
    {
        return __('dunning.model.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('dunning.model.plural');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = DunningDraft::query()->pending()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('invoice.company'))
            ->defaultSort('generated_on', 'desc')
            ->emptyStateHeading(__('dunning.empty_heading'))
            ->filters([
                SelectFilter::make('status')->label(__('dunning.fields.status'))->options(DunningDraftStatus::class)
                    ->default(DunningDraftStatus::Draft->value),
            ])
            ->columns([
                TextColumn::make('invoice.number')->label(__('dunning.fields.invoice'))
                    ->url(fn (DunningDraft $record): string => InvoiceResource::getUrl('view', ['record' => $record->invoice])),
                TextColumn::make('invoice.company.legal_name')->label(__('dunning.fields.client')),
                TextColumn::make('step_days')->label(__('dunning.fields.step'))->formatStateUsing(fn (int $state): string => __('dunning.fields.step_value', ['days' => $state]))->badge(),
                TextColumn::make('channel')->label(__('dunning.fields.channel'))->badge(),
                TextColumn::make('generated_on')->label(__('dunning.fields.created_on'))->date(),
                TextColumn::make('status')->label(__('dunning.fields.status'))->badge(),
            ])
            ->recordActions([
                Action::make('send')->label(__('dunning.actions.send.label'))->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (DunningDraft $record): bool => $record->isPending() && $record->channel === DunningChannel::Email)
                    ->authorize('update')
                    ->fillForm(fn (DunningDraft $record): array => ['to' => $record->recipient, 'subject' => $record->subject, 'body' => $record->body])
                    ->schema([
                        TextInput::make('to')->label(__('dunning.actions.send.to'))->email()->required(),
                        TextInput::make('subject')->label(__('dunning.actions.send.subject'))->required()->maxLength(255),
                        Textarea::make('body')->label(__('dunning.actions.send.body'))->required()->rows(10),
                    ])
                    ->modalSubmitActionLabel(__('dunning.actions.send.submit'))
                    ->action(self::guarded(function (DunningDraft $record, array $data): void {
                        app(SendDunning::class)->handle($record, $data['to'], $data['subject'], $data['body']);
                        Notification::make()->success()->title(__('dunning.actions.send.sent'))->send();
                    })),
                Action::make('downloadLetter')->label(__('dunning.actions.download_letter'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->visible(fn (DunningDraft $record): bool => $record->channel === DunningChannel::Letter)
                    ->authorize('view')
                    ->action(function (DunningDraft $record): StreamedResponse {
                        $pdf = app(DunningLetterPdf::class);
                        $content = $pdf->render($record);

                        return response()->streamDownload(function () use ($content): void {
                            echo $content;
                        }, $pdf->filename($record), ['Content-Type' => 'application/pdf']);
                    }),
                Action::make('posted')->label(__('dunning.actions.posted.label'))->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (DunningDraft $record): bool => $record->isPending() && $record->channel === DunningChannel::Letter)
                    ->authorize('update')->requiresConfirmation()
                    ->action(self::guarded(function (DunningDraft $record): void {
                        app(MarkDunningPosted::class)->handle($record);
                        Notification::make()->success()->title(__('dunning.actions.posted.done'))->send();
                    })),
                Action::make('dismiss')->label(__('dunning.actions.dismiss.label'))->icon(Heroicon::OutlinedXMark)->color('gray')
                    ->visible(fn (DunningDraft $record): bool => $record->isPending())
                    ->authorize('update')->requiresConfirmation()
                    ->action(self::guarded(function (DunningDraft $record): void {
                        app(DismissDunning::class)->handle($record);
                        Notification::make()->success()->title(__('dunning.actions.dismiss.done'))->send();
                    })),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDunningDrafts::route('/')];
    }

    /**
     * Shows the message of the violated rule instead of a 500 error.
     *
     * @param  Closure(DunningDraft, array<string, mixed>): void  $callback
     */
    private static function guarded(Closure $callback): Closure
    {
        return function (DunningDraft $record, array $data = []) use ($callback): void {
            try {
                $callback($record, $data);
            } catch (DunningException $e) {
                Notification::make()->danger()->title($e->getMessage())->send();
            }
        };
    }
}
