<?php

namespace App\Filament\Resources\InboundRequests;

use App\Actions\Inbound\AttachInboundToCompany;
use App\Actions\Inbound\AttachInboundToContact;
use App\Actions\Inbound\ConvertInboundToProspect;
use App\Actions\Inbound\CreateOpportunityFromInbound;
use App\Actions\Inbound\DismissInbound;
use App\Enums\InboundRequestStatus;
use App\Exceptions\InboundException;
use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\InboundRequests\Pages\ListInboundRequests;
use App\Filament\Resources\Opportunities\OpportunityResource;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Company;
use App\Models\Contact;
use App\Models\InboundRequest;
use App\Models\User;
use App\Support\Inbound\InboundSuggestions;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * "Inbound requests": website form and e-mails received on folio@. A
 * contact whose address matches is suggested (one-click link); nothing
 * enters their history without confirmation, since the declared address may be
 * spoofed. Otherwise: prospect, existing company, existing contact, ignore,
 * spam. Text displayed raw.
 */
class InboundRequestResource extends Resource
{
    use HidesNavigationIconInGlass;
    use SentenceCaseLabels;

    protected static ?string $model = InboundRequest::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-inbox';

    protected static ?int $navigationSort = 0;

    public static function getNavigationBadge(): ?string
    {
        $count = InboundRequest::query()->where('status', InboundRequestStatus::New)->count();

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

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('themes.prospecting');
    }

    public static function getModelLabel(): string
    {
        return __('inbound.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inbound.plural_model_label');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'contact', 'suggestedContact.company']))
            ->defaultSort('received_at', 'desc')
            ->emptyStateHeading(__('inbound.table.empty_heading'))
            ->emptyStateDescription(__('inbound.table.empty_description'))
            ->filters([
                SelectFilter::make('status')->label(__('inbound.fields.status'))->options(InboundRequestStatus::class)
                    ->default(InboundRequestStatus::New->value),
            ])
            ->columns([
                TextColumn::make('received_at')->label(__('inbound.fields.received_at'))->dateTime(),
                TextColumn::make('source')->label(__('inbound.fields.source'))->badge()
                    ->description(fn (InboundRequest $record): ?string => $record->source_name),
                TextColumn::make('from_name')->label(__('inbound.fields.name'))->placeholder('—'),
                TextColumn::make('from_email')->label(__('inbound.fields.email')),
                TextColumn::make('suggestedContact.full_name')->label(__('inbound.fields.known_contact'))->placeholder('—')
                    ->description(fn (InboundRequest $record): ?string => $record->suggestedContact?->company->legal_name),
                TextColumn::make('company.legal_name')->label(__('inbound.fields.company'))->placeholder('—')
                    ->url(fn (InboundRequest $record): ?string => $record->company !== null ? CompanyResource::getUrl('edit', ['record' => $record->company]) : null),
                TextColumn::make('status')->label(__('inbound.fields.status'))->badge(),
            ])
            ->recordActions([
                Action::make('read')->label(__('inbound.actions.read'))->icon(Heroicon::OutlinedEye)->color('gray')
                    ->authorize('view')
                    ->modalHeading(fn (InboundRequest $record): string => $record->subject ?? __('inbound.default_subject'))
                    ->modalSubmitAction(false)->modalCancelActionLabel(__('inbound.actions.close'))
                    ->schema([
                        TextEntry::make('from_name')->label(__('inbound.fields.name'))->placeholder('—'),
                        TextEntry::make('from_email')->label(__('inbound.fields.email')),
                        TextEntry::make('phone')->label(__('inbound.fields.phone'))->placeholder('—'),
                        TextEntry::make('company_name')->label(__('inbound.fields.company_name'))->placeholder('—'),
                        TextEntry::make('source_name')->label(__('inbound.fields.form'))->placeholder('—'),
                        TextEntry::make('deadline')->label(__('inbound.fields.deadline'))->placeholder('—'),
                        // Plain text only: never rendered as HTML.
                        TextEntry::make('body')->label(__('inbound.fields.body'))->extraAttributes(['class' => 'whitespace-pre-line']),
                    ]),
                Action::make('attachSuggested')
                    ->label(fn (InboundRequest $record): string => __('inbound.actions.attach_suggested', ['name' => $record->suggestedContact->full_name ?? __('inbound.actions.this_contact')]))
                    ->icon(Heroicon::OutlinedLink)->color('success')
                    ->visible(fn (InboundRequest $record): bool => $record->isPending() && $record->suggestedContact !== null)
                    ->authorize('update')->requiresConfirmation()
                    ->modalDescription(__('inbound.actions.attach_suggested_description'))
                    ->action(self::guarded(function (InboundRequest $record): void {
                        app(AttachInboundToContact::class)->handle($record, $record->suggestedContact()->firstOrFail(), self::user());
                        Notification::make()->success()->title(__('inbound.notifications.attached_to_contact'))->send();
                    })),
                Action::make('createProspect')->label(__('inbound.actions.create_prospect'))->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn (InboundRequest $record): bool => $record->isPending() && $record->suggestedContact === null)
                    ->authorize('update')
                    ->fillForm(fn (InboundRequest $record): array => [
                        'legal_name' => self::companyGuess($record),
                        ...self::splitName($record),
                    ])
                    ->schema([
                        TextInput::make('legal_name')->label(__('inbound.fields.legal_name'))->required()->maxLength(255),
                        TextInput::make('first_name')->label(__('inbound.fields.first_name'))->maxLength(255),
                        TextInput::make('last_name')->label(__('inbound.fields.name'))->required()->maxLength(255),
                    ])
                    ->modalSubmitActionLabel(__('inbound.actions.create_prospect_submit'))
                    ->action(self::guarded(function (InboundRequest $record, array $data): void {
                        app(ConvertInboundToProspect::class)->handle($record, $data, self::user());
                        Notification::make()->success()->title(__('inbound.notifications.prospect_created'))->send();
                    })),
                ActionGroup::make([
                    Action::make('attachToCompany')->label(__('inbound.actions.attach_to_company'))->icon(Heroicon::OutlinedBuildingOffice)
                        ->visible(fn (InboundRequest $record): bool => $record->isPending())
                        ->authorize('update')
                        ->fillForm(fn (InboundRequest $record): array => [
                            'company_id' => InboundSuggestions::companies($record)->first()?->id,
                            ...self::splitName($record),
                        ])
                        ->schema(fn (InboundRequest $record): array => [
                            Select::make('company_id')->label(__('inbound.fields.company'))->required()->searchable()
                                ->helperText(InboundSuggestions::companies($record)->isNotEmpty() ? __('inbound.helpers.company_suggestion') : null)
                                ->options(fn (): array => InboundSuggestions::companies($record)->pluck('legal_name', 'id')->all())
                                ->getSearchResultsUsing(fn (string $search): array => Company::query()->where('legal_name', 'like', '%'.$search.'%')->orderBy('legal_name')->limit(20)->pluck('legal_name', 'id')->all())
                                ->getOptionLabelUsing(fn ($value): ?string => Company::query()->find($value)?->legal_name),
                            TextInput::make('first_name')->label(__('inbound.fields.first_name'))->maxLength(255),
                            TextInput::make('last_name')->label(__('inbound.fields.name'))->required()->maxLength(255),
                        ])
                        ->modalSubmitActionLabel(__('inbound.actions.attach_to_company_submit'))
                        ->action(self::guarded(function (InboundRequest $record, array $data): void {
                            app(AttachInboundToCompany::class)->handle($record, Company::query()->findOrFail($data['company_id']), $data, self::user());
                            Notification::make()->success()->title(__('inbound.notifications.contact_added'))->send();
                        })),
                    Action::make('attachToContact')->label(__('inbound.actions.attach_to_contact'))->icon(Heroicon::OutlinedLink)
                        ->visible(fn (InboundRequest $record): bool => $record->isPending())
                        ->authorize('update')
                        ->schema([
                            Select::make('contact_id')->label(__('inbound.fields.contact'))->required()->searchable()
                                ->helperText(__('inbound.helpers.secondary_address'))
                                ->getSearchResultsUsing(fn (string $search): array => Contact::query()->with('company')->whereNull('anonymized_at')
                                    ->where(fn ($query) => $query->where('last_name', 'like', '%'.$search.'%')->orWhere('first_name', 'like', '%'.$search.'%'))
                                    ->limit(20)->get()->mapWithKeys(fn (Contact $contact): array => [$contact->id => "{$contact->full_name} ({$contact->company->legal_name})"])->all())
                                ->getOptionLabelUsing(fn ($value): ?string => Contact::query()->find($value)?->full_name),
                        ])
                        ->modalSubmitActionLabel(__('inbound.actions.attach_to_contact_submit'))
                        ->action(self::guarded(function (InboundRequest $record, array $data): void {
                            app(AttachInboundToContact::class)->handle($record, Contact::query()->findOrFail($data['contact_id']), self::user());
                            Notification::make()->success()->title(__('inbound.notifications.attached_to_contact'))->send();
                        })),
                    Action::make('createOpportunity')->label(__('inbound.actions.create_opportunity'))->icon(Heroicon::OutlinedBriefcase)
                        ->visible(fn (InboundRequest $record): bool => $record->company_id !== null && $record->opportunity_id === null)
                        ->authorize('update')
                        ->fillForm(fn (InboundRequest $record): array => ['title' => Str::limit(Str::squish($record->body), 80, '…')])
                        ->schema([TextInput::make('title')->label(__('inbound.fields.title'))->required()->maxLength(255)])
                        ->modalSubmitActionLabel(__('inbound.actions.create_opportunity_submit'))
                        ->action(self::guarded(function (InboundRequest $record, array $data): void {
                            $opportunity = app(CreateOpportunityFromInbound::class)->handle($record, $data['title']);
                            Notification::make()->success()->title(__('inbound.notifications.opportunity_created'))
                                ->actions([Action::make('open')->label(__('inbound.actions.open'))->url(OpportunityResource::getUrl('edit', ['record' => $opportunity]))])
                                ->send();
                        })),
                    Action::make('ignore')->label(__('inbound.actions.ignore'))->icon(Heroicon::OutlinedXMark)->color('gray')
                        ->visible(fn (InboundRequest $record): bool => $record->isPending())
                        ->authorize('update')->requiresConfirmation()
                        ->modalDescription(__('inbound.actions.deleted_after_30_days'))
                        ->action(self::guarded(function (InboundRequest $record): void {
                            app(DismissInbound::class)->handle($record, InboundRequestStatus::Ignored, self::user());
                            Notification::make()->success()->title(__('inbound.notifications.ignored'))->send();
                        })),
                    Action::make('spam')->label(__('inbound.actions.spam'))->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (InboundRequest $record): bool => $record->isPending())
                        ->authorize('update')->requiresConfirmation()
                        ->modalDescription(__('inbound.actions.deleted_after_30_days'))
                        ->action(self::guarded(function (InboundRequest $record): void {
                            app(DismissInbound::class)->handle($record, InboundRequestStatus::Spam, self::user());
                            Notification::make()->success()->title(__('inbound.notifications.spam'))->send();
                        })),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListInboundRequests::route('/')];
    }

    /**
     * @return array{first_name: string|null, last_name: string}
     */
    private static function splitName(InboundRequest $record): array
    {
        $name = trim((string) $record->from_name);
        if ($name === '') {
            return ['first_name' => null, 'last_name' => Str::before($record->from_email, '@')];
        }

        $parts = preg_split('/\s+/u', $name) ?: [$name];

        return count($parts) === 1
            ? ['first_name' => null, 'last_name' => $parts[0]]
            : ['first_name' => array_shift($parts), 'last_name' => implode(' ', $parts)];
    }

    private static function companyGuess(InboundRequest $record): string
    {
        return $record->company_name
            ?? InboundSuggestions::companies($record)->first()->legal_name
            ?? (string) ($record->from_name ?: $record->from_email);
    }

    private static function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * Shows the rule that was not met instead of an error page.
     *
     * @param  Closure(InboundRequest, array<string, mixed>): void  $callback
     */
    private static function guarded(Closure $callback): Closure
    {
        return function (InboundRequest $record, array $data = []) use ($callback): void {
            try {
                $callback($record, $data);
            } catch (InboundException $e) {
                Notification::make()->danger()->title($e->getMessage())->send();
            }
        };
    }
}
