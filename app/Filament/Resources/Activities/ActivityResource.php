<?php

namespace App\Filament\Resources\Activities;

use App\Filament\Concerns\SentenceCaseLabels;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use App\Models\User;
use App\Models\UserInvitation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Audit log: viewable, never editable from the interface.
 * Values of encrypted fields do not appear there (see LogsModelActivity).
 */
class ActivityResource extends Resource
{
    // Reached from the Settings page (user menu), not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    use SentenceCaseLabels;

    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-list';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'journal';

    public static function getModelLabel(): string
    {
        return __('activity.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('activity.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('activity.navigation');
    }

    /** @var array<class-string, string> */
    private const SUBJECTS = [
        Company::class => 'company',
        Contact::class => 'contact',
        Interaction::class => 'interaction',
        Opportunity::class => 'opportunity',
        PipelineStage::class => 'pipeline_stage',
        User::class => 'user',
        UserInvitation::class => 'invitation',
    ];

    /**
     * Subject classes with their translated label.
     *
     * @return array<class-string, string>
     */
    private static function subjects(): array
    {
        return array_map(fn (string $key): string => __('activity.subjects.'.$key), self::SUBJECTS);
    }

    /**
     * @return array<string, string>
     */
    private static function domains(): array
    {
        return [
            'crm' => __('activity.domains.crm'),
            'settings' => __('activity.domains.settings'),
            'security' => __('activity.domains.security'),
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('created_at')->label(__('activity.date'))->dateTime('d/m/Y H:i:s'),
                TextEntry::make('causer.name')->label(__('activity.by'))->placeholder(__('activity.system')),
                TextEntry::make('subject_type')->label(__('activity.subject'))
                    ->formatStateUsing(fn (?string $state, Activity $record): string => self::subjectLabel($record)),
                TextEntry::make('description')->label(__('activity.action')),
                KeyValueEntry::make('changes_new')->label(__('activity.new_values'))
                    ->state(fn (Activity $record): array => self::flatten($record->attribute_changes?->get('attributes')))
                    ->columnSpanFull(),
                KeyValueEntry::make('changes_old')->label(__('activity.old_values'))
                    ->state(fn (Activity $record): array => self::flatten($record->attribute_changes?->get('old')))
                    ->columnSpanFull(),
                TextEntry::make('sensitive')->label(__('activity.encrypted_fields'))
                    ->state(fn (Activity $record): string => implode(', ', (array) ($record->attribute_changes?->get('champs_chiffres') ?? $record->properties?->get('champs') ?? [])))
                    ->placeholder('—')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Security and settings entries (e-mails, addresses, devices, role changes) are for the owner only.
     *
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user instanceof User || ! $user->isOwner()) {
            $query->whereNotIn('log_name', ['security', 'settings']);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('causer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('activity.date'))->dateTime()->sortable(),
                TextColumn::make('causer.name')->label(__('activity.by'))->placeholder(__('activity.system')),
                TextColumn::make('log_name')->label(__('activity.domain'))->badge()
                    ->formatStateUsing(fn (?string $state): string => self::domains()[(string) $state] ?? (string) $state),
                TextColumn::make('subject_type')->label(__('activity.subject'))
                    ->formatStateUsing(fn (?string $state, Activity $record): string => self::subjectLabel($record)),
                TextColumn::make('description')->label(__('activity.action')),
            ])
            ->filters([
                SelectFilter::make('log_name')->label(__('activity.domain'))->options(self::domains()),
                SelectFilter::make('subject_type')->label(__('activity.subject'))->options(self::subjects()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
        ];
    }

    private static function subjectLabel(Activity $record): string
    {
        if ($record->subject_type === null) {
            return $record->properties?->get('groupe') !== null ? __('activity.settings_group', ['group' => $record->properties->get('groupe')]) : '—';
        }

        return (self::subjects()[$record->subject_type] ?? class_basename($record->subject_type)).' #'.$record->subject_id;
    }

    /**
     * @return array<string, string>
     */
    private static function flatten(mixed $values): array
    {
        return Collection::make(is_array($values) ? $values : [])
            ->map(fn (mixed $value): string => match (true) {
                $value === null => '—',
                is_bool($value) => $value ? __('common.yes') : __('common.no'),
                is_scalar($value) => (string) $value,
                default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            })
            ->all();
    }
}
